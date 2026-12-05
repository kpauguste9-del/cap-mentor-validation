<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GroupSimulationTest extends TestCase
{
    use RefreshDatabase;

    private function state(int $turn = 0): array
    {
        $parameters = json_decode(file_get_contents(base_path('services/cap-mentor-engine/rl/group_parameters.json')), true);
        $students = array_map(fn ($student) => $student + ['idle' => 0, 'interventions' => 0], $parameters['students']);

        return ['version' => 'group-v1', 'goal' => 'participation', 'turn' => $turn, 'students' => $students, 'address' => 'all', 'last_speaker' => 'sami', 'last_action' => null, 'last_teacher' => [0, 0, 0, 0], 'distractions' => 0, 'events' => []];
    }

    public function test_group_is_encrypted_owned_and_accepts_addressees(): void
    {
        config(['simulation.enabled' => true, 'group_simulation.enabled' => true, 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::preventStrayRequests();
        Http::fake([
            '127.0.0.1:8765/group/start' => Http::response(['state' => $this->state(), 'opening' => ['role' => 'assistant', 'speaker' => 'sami', 'emotion' => 'worried', 'text' => 'Comment commencer ?']]),
            '127.0.0.1:8765/group/turn' => Http::response(['state' => $this->state(1), 'reply' => ['role' => 'assistant', 'speaker' => 'ines', 'emotion' => 'open', 'text' => 'Je peux proposer une idée.']]),
            '127.0.0.1:8765/audio' => Http::response("RIFF\0\0\0\0WAVE"),
        ]);
        $owner = User::factory()->create();
        $run = $this->actingAs($owner)->postJson('/simulation', ['character' => 'group', 'goal' => 'participation'])->assertCreated()->assertJsonPath('group.goal', 'participation')->assertJsonPath('maxTurns', 12)->json();
        $this->assertStringNotContainsString('students', DB::table('mentor_simulations')->where('id', $run['id'])->value('group_state'));
        $url = '/simulation/'.$run['id'];
        $this->postJson($url.'/tour', ['revision' => 0, 'text' => 'Inès, essayez un exemple.', 'addressee' => 'ines'])->assertOk()->assertJsonPath('messages.2.speaker', 'ines');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/group/turn') && $request['addressee'] === 'ines');
        $this->postJson($url.'/tour', ['revision' => 0, 'text' => 'Une autre réponse'])->assertStatus(409);
        $this->postJson($url.'/tour', ['revision' => 1, 'text' => 'Bonjour', 'addressee' => 'outsider'])->assertUnprocessable();
        $this->get($url.'/audio/2')->assertOk();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/audio') && $request['character'] === 'nadia');
        $this->actingAs(User::factory()->create())->postJson($url.'/tour', ['revision' => 1, 'text' => 'Bonjour'])->assertNotFound();
        $this->actingAs($owner);
        config(['group_simulation.enabled' => false]);
        $this->postJson('/simulation', ['character' => 'group'])->assertUnprocessable();
        $this->postJson($url.'/tour', ['revision' => 1, 'text' => 'Bonjour'])->assertNotFound();
    }

    public function test_bad_group_response_is_not_saved(): void
    {
        config(['simulation.enabled' => true, 'group_simulation.enabled' => true, 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:8765/group/start' => Http::response(['state' => ['turn' => 0], 'opening' => ['role' => 'assistant', 'text' => 'Invalid']])]);
        $this->actingAs(User::factory()->create())->postJson('/simulation', ['character' => 'group'])->assertStatus(503);
        $this->assertDatabaseCount('mentor_simulations', 0);
    }
}
