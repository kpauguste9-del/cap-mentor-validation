<?php

namespace Tests\Feature;

use App\Models\MentorSimulation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MentorSimulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_contact_uses_the_reference_opening_and_private_audio(): void
    {
        config(['simulation.enabled' => true, 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::preventStrayRequests();
        Http::fake([
            '127.0.0.1:8765/audio' => Http::response("RIFF\x00\x00\x00\x00WAVE"),
            '127.0.0.1:8765/turn' => Http::sequence()
                ->push(['text' => 'Sami pourrait vous expliquer.', 'emotion' => 'open'])
                ->push(['text' => 'Les fractions me découragent.', 'emotion' => 'worried'])
                ->push(['text' => 'Comment l’aiderez-vous à reprendre confiance ?', 'emotion' => 'reserved']),
        ]);

        $opening = "Bonjour. Je préfère être franche avec vous : nous avons déjà essayé plusieurs professeurs et rien n'a vraiment changé. Mon fils commence même à détester les mathématiques. Comment puis-je savoir que cette fois sera différente ?";
        $run = $this->actingAs(User::factory()->create())
            ->postJson('/simulation', ['character' => 'premier-contact'])
            ->assertCreated()
            ->assertJsonPath('character', 'premier-contact')
            ->assertJsonPath('messages.0.text', $opening)
            ->assertJsonPath('messages.0.emotion', 'worried')
            ->json();

        $this->get('/simulation/'.$run['id'].'/audio/0')->assertOk()->assertHeader('Content-Type', 'audio/wav');
        Http::assertSent(fn (Request $request) => $request['character'] === 'premier-contact' && $request['text'] === $opening);
        $this->postJson('/simulation/'.$run['id'].'/tour', ['text' => 'Je comprends votre inquiétude.', 'revision' => 0])->assertOk();
        $this->postJson('/simulation/'.$run['id'].'/tour', ['text' => 'Sami, que souhaites-tu me dire ?', 'revision' => 1])
            ->assertOk()->assertJsonPath('messages.4.speaker', 'sami');
        $this->get('/simulation/'.$run['id'].'/audio/4')->assertOk();
        Http::assertSent(fn (Request $request) => $request->url() === 'http://127.0.0.1:8765/audio' && $request['character'] === 'sami');
        $this->postJson('/simulation/'.$run['id'].'/tour', ['text' => 'Regardons un exemple ensemble.', 'revision' => 2])->assertOk();
        Http::assertSent(fn (Request $request) => $request->url() === 'http://127.0.0.1:8765/turn'
            && $request['character'] === 'premier-contact' && ($request['messages'][4]['speaker'] ?? null) === 'sami');
    }

    public function test_turns_are_private_encrypted_and_revision_checked(): void
    {
        config(['simulation.enabled' => true, 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::preventStrayRequests();
        Http::fake([
            '127.0.0.1:8765/turn' => Http::response(['text' => 'Pourriez-vous me donner un exemple ?', 'emotion' => 'reserved']),
            '127.0.0.1:8765/review' => Http::response(['criteria' => [], 'exercise' => 'Proposer une étape précise.']),
            '127.0.0.1:8765/audio' => Http::response("RIFF\x00\x00\x00\x00WAVE"),
        ]);
        $this->postJson('/simulation', ['character' => 'nadia'])->assertUnauthorized();
        $owner = User::factory()->create();
        $run = $this->actingAs($owner)->postJson('/simulation', ['character' => 'nadia'])->assertCreated()->assertJsonPath('revision', 0)->assertJsonPath('review', null)->json();
        $url = '/simulation/'.$run['id'];
        $message = 'Sami réussit à comparer deux fractions.';
        $this->postJson("$url/bilan", ['revision' => 0])->assertUnprocessable();
        $this->postJson("$url/tour", ['text' => $message, 'revision' => 0])
            ->assertOk()->assertJsonPath('revision', 1);
        $this->postJson("$url/tour", ['text' => $message, 'revision' => 0])->assertConflict();
        $this->assertStringNotContainsString($message, MentorSimulation::findOrFail($run['id'])->getRawOriginal('messages'));
        $this->postJson("$url/tour", ['text' => 'Je proposerai un exercice.', 'revision' => 1])->assertOk();
        Http::assertSent(fn (Request $request) => $request->url() === 'http://127.0.0.1:8765/turn'
            && $request['messages'][1]['text'] === $message && ! isset($request['user_id']));

        $this->actingAs(User::factory()->create())->get("$url/audio/0")->assertNotFound();
        $this->postJson("$url/tour", ['text' => 'Bonjour', 'revision' => 2])->assertNotFound();
        $this->actingAs($owner)->get("$url/audio/0")->assertOk()->assertHeader('Content-Type', 'audio/wav');
        $this->get("$url/audio/1")->assertNotFound();
        $this->postJson("$url/bilan", ['revision' => 2])->assertOk()->assertJsonPath('revision', 3);
        $this->postJson("$url/tour", ['text' => 'Bonjour', 'revision' => 3])->assertConflict();
        $this->deleteJson($url)->assertNoContent();
        $this->get("$url/audio/0")->assertNotFound();
    }

    public function test_failed_engine_call_preserves_the_session_and_expired_runs_are_purged(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/simulation', ['character' => 'nadia'])->assertNotFound();
        config(['simulation.enabled' => true, 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::fake(['127.0.0.1:8765/turn' => Http::response([], 502)]);
        $id = $this->postJson('/simulation', ['character' => 'yassine'])->assertCreated()->json('id');
        $this->postJson("/simulation/$id/tour", ['text' => 'Je comprends.', 'revision' => 0])->assertServiceUnavailable();
        $this->assertDatabaseHas('mentor_simulations', ['id' => $id, 'revision' => 0]);
        $this->travel(8)->days();
        $this->get("/simulation/$id/audio/0")->assertNotFound();
        $this->artisan('cap:purge-simulations')->assertSuccessful();
        $this->assertDatabaseMissing('mentor_simulations', ['id' => $id]);
    }
}
