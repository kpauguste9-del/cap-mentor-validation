<?php

namespace Tests\Feature;

use App\Models\MentorSimulation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FieldScenarioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['simulation.enabled' => true, 'simulation.engine_port' => 8765, 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::preventStrayRequests();
    }

    public function test_bank_respects_the_engine_contract_and_names_no_real_family(): void
    {
        $bank = config('field_scenarios.scenarios');
        $this->assertGreaterThanOrEqual(9, count($bank));
        foreach (['ecoute', 'clarte', 'suite'] as $focus) {
            $this->assertNotEmpty(array_filter($bank, fn ($card) => $card['focus'] === $focus), $focus);
            foreach (config('field_scenarios.settings.'.$focus) as $setting) {
                $this->assertLessThanOrEqual(120, mb_strlen($setting));
            }
        }
        foreach ($bank as $key => $card) {
            $this->assertContains($card['voice'], ['nadia', 'yassine'], $key);
            $this->assertContains($card['emotion'], ['reserved', 'worried', 'open'], $key);
            $this->assertLessThanOrEqual(90, mb_strlen($card['title']), $key);
            $this->assertLessThanOrEqual(420, mb_strlen($card['opening']), $key);
            $this->assertLessThanOrEqual(220, mb_strlen($card['success']), $key);
            $this->assertLessThanOrEqual(1000, mb_strlen($card['persona']), $key);
            $this->assertStringContainsString('Tu es '.$card['name'], $card['persona'], $key);
        }
    }

    public function test_teacher_plays_a_field_scenario_with_its_frozen_card(): void
    {
        Http::fake(['127.0.0.1:8765/turn' => Http::response(['text' => 'Merci de le reconnaître.', 'emotion' => 'open'])]);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/simulation')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('simulation')
            ->where('fieldScenarios.retard-premier-cours.name', 'Nawal')
            ->missing('fieldScenarios.retard-premier-cours.persona'));

        $created = $this->postJson('/simulation', ['scenario' => 'retard-premier-cours'])->assertCreated()
            ->assertJsonPath('character', 'nadia')
            ->assertJsonPath('scenario.title', 'Trente minutes de retard au premier cours')
            ->assertJsonPath('messages.0.text', config('field_scenarios.scenarios.retard-premier-cours.opening'))
            ->assertJsonMissingPath('scenario.persona')->json();

        $this->postJson('/simulation/'.$created['id'].'/tour', ['text' => 'Je suis désolé, ce retard a gâché sa première séance.', 'revision' => 0])->assertOk();
        Http::assertSent(fn (Request $request) => $request['character'] === 'nadia'
            && $request['card']['name'] === 'Nawal' && $request['card']['focus'] === 'ecoute');

        $this->postJson('/simulation', ['scenario' => 'inconnu'])->assertUnprocessable();
    }

    public function test_generation_uses_field_settings_and_falls_back_to_the_bank(): void
    {
        Http::fake(['127.0.0.1:8765/scenario' => Http::response([], 502)]);
        $user = User::factory()->create();
        $run = MentorSimulation::create([
            'user_id' => $user->id,
            'character' => 'nadia',
            'messages' => [['role' => 'user', 'text' => 'Bonjour']],
            'review' => ['criteria' => [
                ['key' => 'ecoute', 'quote' => 'Exemple'],
                ['key' => 'clarte', 'quote' => ''],
                ['key' => 'suite', 'quote' => 'Exemple'],
            ]],
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($user)->postJson('/simulation/'.$run->id.'/scenario')->assertOk()
            ->assertJsonPath('suggestion.title', config('field_scenarios.scenarios.pas-de-progres.title'))
            ->assertJsonPath('suggestion.focus_label', 'Clarté et précision');
        Http::assertSent(fn (Request $request) => $request['focus'] === 'clarte'
            && in_array($request['setting'], config('field_scenarios.settings.clarte'), true));

        $this->postJson('/simulation/'.$run->id.'/scenario/lancer')->assertCreated()
            ->assertJsonPath('messages.0.text', config('field_scenarios.scenarios.pas-de-progres.opening'));
    }

    public function test_stopped_engine_still_yields_a_bank_scenario(): void
    {
        config(['simulation.engine_token' => '']);
        $user = User::factory()->create();
        $run = MentorSimulation::create([
            'user_id' => $user->id,
            'character' => 'nadia',
            'messages' => [['role' => 'user', 'text' => 'Bonjour']],
            'review' => ['criteria' => [['key' => 'ecoute', 'quote' => '']]],
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($user)->postJson('/simulation/'.$run->id.'/scenario')->assertOk()
            ->assertJsonPath('suggestion.focus_label', 'Écoute et reformulation');
        Http::assertNothingSent();
    }
}
