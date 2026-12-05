<?php

namespace Tests\Feature;

use App\Models\MentorSimulation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MentorScenarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_suggests_a_private_idempotent_scenario_with_a_frozen_card(): void
    {
        config(['simulation.enabled' => true, 'simulation.engine_port' => 8765, 'simulation.engine_token' => str_repeat('x', 32)]);
        $card = [
            'title' => 'Un objectif avant la reprise',
            'name' => 'Leïla',
            'role' => 'Parent hésitant',
            'scenario' => 'Leïla veut savoir comment mesurer un premier progrès en géométrie.',
            'persona' => 'Tu es Leïla et tu veux un indicateur simple.',
            'opening' => 'Comment pourrai-je savoir si Léon a progressé ?',
            'success' => 'Fixer une action observable et un moment pour en parler.',
            'focus' => 'suite',
            'voice' => 'nadia',
        ];
        Http::preventStrayRequests();
        Http::fake([
            '127.0.0.1:8765/scenario' => Http::sequence()
                ->push(array_replace($card, ['scenario' => config('simulation.characters.nadia.scenario')]))
                ->push($card),
            '127.0.0.1:8765/turn' => Http::response(['text' => 'Nous pouvons essayer.', 'emotion' => 'open']),
        ]);

        $user = User::factory()->create();
        $run = MentorSimulation::create([
            'user_id' => $user->id,
            'character' => 'nadia',
            'messages' => [['role' => 'user', 'text' => 'Donnée qui doit rester dans Laravel']],
            'review' => ['criteria' => [
                ['key' => 'ecoute', 'quote' => 'Exemple'],
                ['key' => 'clarte', 'quote' => 'Exemple'],
                ['key' => 'suite', 'quote' => ''],
            ]],
            'expires_at' => now()->addDay(),
        ]);
        $path = '/simulation/'.$run->id.'/scenario';
        $this->actingAs(User::factory()->create())->postJson($path)->assertNotFound();
        $this->actingAs($user)->postJson($path.'/lancer')->assertConflict();
        $this->postJson($path)->assertOk()->assertJsonPath('suggestion.title', $card['title'])
            ->assertJsonMissingPath('suggestion.persona');
        $this->postJson($path)->assertOk()->assertJsonPath('suggestion.title', $card['title']);
        $this->assertStringNotContainsString($card['title'], $run->refresh()->getRawOriginal('next_scenario'));
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request['focus'] === 'suite'
            && ! isset($request['messages'], $request['review']));

        $created = $this->postJson($path.'/lancer')->assertCreated()
            ->assertJsonPath('scenario.title', $card['title'])->assertJsonPath('messages.0.text', $card['opening'])
            ->assertJsonMissingPath('scenario.persona')->json();

        $this->postJson($path.'/lancer')->assertOk()->assertJsonPath('id', $created['id']);
        $this->postJson('/simulation/'.$created['id'].'/tour', ['text' => 'Commençons vendredi.', 'revision' => 0])->assertOk();
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/turn')
            && $request['card']['name'] === 'Leïla' && $request['card']['focus'] === 'suite');
    }
}
