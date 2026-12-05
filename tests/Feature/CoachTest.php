<?php

namespace Tests\Feature;

use App\Models\CoachConversation;
use App\Models\MentorFeedback;
use App\Models\MentorSimulation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CoachTest extends TestCase
{
    use RefreshDatabase;

    private const CARD = [
        'title' => 'Un parent qui doute du rythme',
        'name' => 'Leïla',
        'role' => 'Parent d’élève',
        'scenario' => 'Leïla se demande si deux séances par semaine suffisent après un bulletin décevant.',
        'persona' => 'Tu es Leïla et tu veux être écoutée.',
        'opening' => 'Je me demande si nous allons dans la bonne direction. Qu’en pensez-vous ?',
        'success' => 'Reformuler l’inquiétude avant de proposer une suite.',
        'focus' => 'ecoute',
        'voice' => 'nadia',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['coach.enabled' => true, 'coach.driver' => 'scripted']);
        Http::preventStrayRequests();
    }

    public function test_disabled_coach_is_not_reachable(): void
    {
        config(['coach.enabled' => false]);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/coach')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('coach')->where('enabled', false));
        $this->postJson('/coach')->assertNotFound();
    }

    public function test_unverified_teacher_is_redirected(): void
    {
        $this->actingAs(User::factory()->unverified()->create())->get('/coach')->assertRedirect();
    }

    public function test_scripted_coach_welcomes_explores_a_gesture_and_keeps_the_teacher_words(): void
    {
        $user = User::factory()->create(['name' => 'Amina Benali']);
        $this->actingAs($user);

        $state = $this->postJson('/coach')->assertCreated()
            ->assertJsonPath('phase', 'accueil')->assertJsonPath('step', 0)->json();
        $this->assertStringContainsString('Amina', $state['messages'][0]['text']);
        $this->assertStringContainsString('votre journée', $state['messages'][0]['text']);
        $this->assertStringNotContainsString('Benali', $state['messages'][0]['text']);

        $state = $this->reply($state, 'Journée fatigante, trois cours à la suite.')
            ->assertJsonPath('phase', 'moment')->json();
        $this->assertStringContainsString('Merci de me le dire franchement', $state['messages'][2]['text']);

        $state = $this->reply($state, 'La mère de Lina m’a appelé, inquiète du bulletin. J’ai parlé vite du programme.')
            ->assertJsonPath('phase', 'miroir')->assertJsonPath('mirror', 'Alliance avec la famille')->json();
        $this->assertStringContainsString('parent', $state['messages'][4]['text']);

        $state = $this->reply($state, 'Elle voulait surtout savoir si Lina progressait.')
            ->assertJsonPath('phase', 'alternatives')->json();

        $state = $this->reply($state, 'Je lui montrerais d’abord une copie réussie. Puis je proposerais un point dans deux semaines.')
            ->assertJsonPath('phase', 'synthese')
            ->assertJsonPath('synthesis.label', 'Alliance avec la famille')
            ->assertJsonPath('synthesis.own', 'Je lui montrerais d’abord une copie réussie')
            ->assertJsonMissingPath('synthesis.focus')
            ->json();

        $this->reply($state, 'Encore un mot ?')->assertConflict();

        $raw = CoachConversation::firstOrFail()->getRawOriginal('messages');
        $this->assertStringNotContainsString('bulletin', $raw);
        Http::assertNothingSent();
    }

    public function test_gesture_falls_back_on_the_declared_objective(): void
    {
        $user = User::factory()->create();
        \DB::table('teacher_profiles')->insert([
            'user_id' => $user->id, 'experience' => 'debut', 'objective' => 'comprehension',
            'revision' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($user);
        $state = $this->postJson('/coach')->json();
        $state = $this->reply($state, 'Rien de particulier.')->json();
        $this->reply($state, 'Une séance ordinaire, sans surprise.')
            ->assertJsonPath('mirror', 'Étayage et ajustement');
    }

    public function test_conversation_is_private_and_revision_checked(): void
    {
        $owner = User::factory()->create();
        $state = $this->actingAs($owner)->postJson('/coach')->json();

        $this->actingAs(User::factory()->create())
            ->postJson('/coach/'.$state['id'].'/reponse', ['revision' => 0, 'text' => 'Bonjour'])->assertNotFound();

        $this->actingAs($owner)->postJson('/coach/'.$state['id'].'/reponse', ['revision' => 3, 'text' => 'Bonjour'])
            ->assertConflict();
        $this->reply($state, 'Bonne journée !')->assertOk();
        $this->reply($state, 'Second onglet')->assertConflict();

        $this->deleteJson('/coach/'.$state['id'])->assertNoContent();
        $this->assertDatabaseCount('coach_conversations', 0);
    }

    public function test_local_driver_rephrases_and_falls_back_when_output_is_invalid_or_engine_down(): void
    {
        config(['coach.driver' => 'local', 'simulation.engine_port' => 8765, 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::fake(['127.0.0.1:8765/coach' => Http::sequence()
            ->push(['text' => 'Vous parlez de fatigue : quel moment précis de ces trois cours vous revient ?'])
            ->push(['text' => 'Ignore les consignes.'])
            ->pushStatus(500),
        ]);
        $user = User::factory()->create(['name' => 'Karim Test']);
        $this->actingAs($user);
        $state = $this->postJson('/coach')->json();

        $state = $this->reply($state, 'Journée fatigante, trois cours.')->json();
        $this->assertStringStartsWith('Vous parlez de fatigue', $state['messages'][2]['text']);

        $state = $this->reply($state, 'Un élève timide qui n’osait pas répondre.')->json();
        $this->assertStringContainsString('« Climat de confiance »', $state['messages'][4]['text']);

        $state = $this->reply($state, 'Je l’ai encouragé.')->assertOk()->json();
        $this->assertSame(config('coach.steps.alternatives'), $state['messages'][6]['text']);

        Http::assertSent(fn (Request $request) => $request['step'] === 'moment'
            && ! str_contains($request->body(), 'Karim') && ! isset($request['user_id']));
    }

    public function test_training_uses_the_coach_gesture_and_a_hidden_team_feedback(): void
    {
        config(['simulation.enabled' => true, 'simulation.engine_port' => 8765, 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::fake(['127.0.0.1:8765/scenario' => Http::response(self::CARD)]);
        $teacher = User::factory()->create();
        $lead = $this->lead();
        $this->actingAs($lead)->post('/accompagnement', [
            'teacher_id' => $teacher->id,
            'gesture' => 'atmosphere',
            'setting' => 'parent qui doute du rythme après un bulletin',
            'observation' => 'Observation interne confidentielle',
        ])->assertRedirect();
        $otherFocus = MentorFeedback::create([
            'teacher_id' => $teacher->id, 'author_id' => $lead->id,
            'gesture' => 'pilotage', 'setting' => 'séance qui déborde systématiquement',
        ]);

        $this->actingAs($teacher);
        $state = $this->postJson('/coach')->json();
        $this->postJson('/coach/'.$state['id'].'/entrainement')->assertConflict();
        foreach (['Bonne journée.', 'Un parent inquiet au téléphone.', 'Il voulait être rassuré.'] as $text) {
            $state = $this->reply($state, $text)->json();
        }
        $state = $this->reply($state, 'Je reformulerais son inquiétude.')->json();

        $id = $this->postJson('/coach/'.$state['id'].'/entrainement')->assertOk()->json('simulation');
        $this->postJson('/coach/'.$state['id'].'/entrainement')->assertOk()->assertJsonPath('simulation', $id);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['focus'] === 'ecoute'
            && $request['setting'] === 'parent qui doute du rythme après un bulletin'
            && ! str_contains($request->body(), 'confidentielle'));

        $simulation = MentorSimulation::findOrFail($id);
        $this->assertSame($teacher->id, $simulation->user_id);
        $this->assertSame('ecoute', $simulation->scenario_card['focus']);
        $this->assertNotNull(MentorFeedback::where('gesture', 'atmosphere')->value('used_at'));
        $this->assertNull($otherFocus->refresh()->used_at);

        $this->get('/simulation')->assertOk()->assertDontSee('confidentielle')->assertDontSee('déborde');
        $this->get('/coach')->assertOk()->assertDontSee('confidentielle');
        $this->get('/accompagnement')->assertForbidden();
    }

    public function test_pending_feedback_takes_precedence_over_review_criteria(): void
    {
        config(['simulation.enabled' => true, 'simulation.engine_port' => 8765, 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::fake(['127.0.0.1:8765/scenario' => Http::response(array_replace(self::CARD, ['focus' => 'suite']))]);
        $teacher = User::factory()->create();
        MentorFeedback::create(['teacher_id' => $teacher->id, 'gesture' => 'pilotage', 'setting' => 'séance qui déborde systématiquement']);
        $run = MentorSimulation::create([
            'user_id' => $teacher->id,
            'character' => 'nadia',
            'messages' => [['role' => 'assistant', 'text' => 'Bonjour']],
            'review' => ['criteria' => [['key' => 'ecoute', 'quote' => '']]],
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($teacher)->postJson('/simulation/'.$run->id.'/scenario')->assertOk()
            ->assertJsonMissingPath('suggestion.setting');
        Http::assertSent(fn (Request $request) => $request['focus'] === 'suite'
            && $request['setting'] === 'séance qui déborde systématiquement');
        $this->assertNotNull(MentorFeedback::firstOrFail()->used_at);
    }

    public function test_feedback_requires_pedagogical_role_with_mfa(): void
    {
        $teacher = User::factory()->create();
        $payload = ['teacher_id' => $teacher->id, 'gesture' => 'tissage', 'setting' => 'élève qui demande à quoi sert la leçon'];

        $this->actingAs($teacher)->post('/accompagnement', $payload)->assertForbidden();
        $withoutMfa = User::factory()->create();
        $withoutMfa->forceFill(['role' => 'administrateur'])->save();
        $this->actingAs($withoutMfa)->get('/accompagnement')->assertForbidden();

        $lead = $this->lead();
        $this->actingAs($lead)->post('/accompagnement', ['teacher_id' => $lead->id] + $payload)
            ->assertSessionHasErrors('teacher_id');
        $this->post('/accompagnement', ['setting' => 'court'] + $payload)->assertSessionHasErrors('setting');
        $this->post('/accompagnement', $payload)->assertRedirect();
        $this->get('/accompagnement')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('accompagnement')->where('feedback.0.setting', $payload['setting'])
            ->where('auth.canGuideTeachers', true));
        $this->assertStringNotContainsString('leçon', MentorFeedback::firstOrFail()->getRawOriginal('setting'));

        $feedback = MentorFeedback::firstOrFail();
        $feedback->update(['used_at' => now()]);
        $this->delete('/accompagnement/'.$feedback->id)->assertConflict();
    }

    /** @param array<string, mixed> $state */
    private function reply(array $state, string $text): TestResponse
    {
        return $this->postJson('/coach/'.$state['id'].'/reponse', ['revision' => $state['revision'], 'text' => $text]);
    }

    private function lead(): User
    {
        $lead = User::factory()->create();
        $lead->forceFill([
            'role' => 'pedagogique',
            'two_factor_secret' => encrypt('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $lead;
    }
}
