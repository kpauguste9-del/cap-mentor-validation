<?php

namespace Tests\Feature;

use App\Models\AssistantThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AgentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        config(['agents.router' => 'rules', 'agents.mentor_driver' => 'scripted',
            'knowledge.answer_driver' => 'extractive', 'knowledge.embedding_driver' => 'none',
            'coach.enabled' => true, 'simulation.enabled' => true,
            'simulation.engine_token' => str_repeat('t', 40)]);
    }

    private function ask(string $question, array $extra = [])
    {
        return $this->postJson('/mentor/questions', $extra + ['question' => $question, 'revision' => 0]);
    }

    public function test_private_entry_requires_a_verified_account(): void
    {
        $this->get('/mentor')->assertRedirect('/login');
        $this->actingAs(User::factory()->unverified()->create())->get('/mentor')->assertRedirect('/email/verify');
        $this->actingAs(User::factory()->create())->get('/mentor')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('mentor')->where('thread', null));
    }

    public function test_editorial_mentor_preserves_private_history_and_recommends_a_real_scenario(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $response = $this->ask('Un parent me reproche mon retard au premier cours.')->assertOk()
            ->assertJsonPath('revision', 1)->assertJsonPath('messages.1.agent', 'mentor')
            ->assertJsonPath('messages.1.mode', 'scripted');
        $actions = $response->json('messages.1.actions');
        $this->assertContains('/simulation?scenario=retard-premier-cours', array_column($actions, 'href'));
        $this->assertStringNotContainsString('reproche', DB::table('assistant_threads')->value('messages'));
        $this->get('/mentor')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('thread.id', $response->json('id'))->has('thread.messages', 2));
        Http::assertNothingSent();
    }

    public function test_document_question_uses_only_the_owners_sources(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($other)->post('/bibliotheque/documents', ['text' => '# Dérivée\nDocument confidentiel de l’autre professeur : dérivée du produit.']);
        $this->actingAs($user)->post('/bibliotheque/documents', ['text' => "# Dérivée du produit\n\nPour deux fonctions dérivables, $(uv)'=u'v+uv'$."]);
        $response = $this->ask('Que dit mon cours sur la dérivée du produit ?')->assertOk()
            ->assertJsonPath('messages.1.agent', 'documentaliste');
        $this->assertCount(1, $response->json('messages.1.sources'));
        $this->assertStringNotContainsString('confidentiel', $response->getContent());
        $this->assertStringContainsString('[1]', $response->json('messages.1.text'));
    }

    public function test_ambiguous_follow_up_keeps_the_previous_domain_and_can_be_overridden(): void
    {
        $this->actingAs(User::factory()->create());
        $first = $this->ask('Que dit mon document sur les intégrales ?')->assertOk();
        $second = $this->ask('Et ensuite ?', ['thread' => $first->json('id'), 'revision' => 1])->assertOk()
            ->assertJsonPath('messages.3.agent', 'documentaliste');
        $this->ask('Et ensuite ?', ['thread' => $second->json('id'), 'revision' => 2, 'agent' => 'mentor'])->assertOk()
            ->assertJsonPath('messages.5.agent', 'mentor');
    }

    public function test_generated_reply_does_not_receive_identity_and_cannot_invent_an_action(): void
    {
        config(['agents.mentor_driver' => 'local']);
        Http::fake(['127.0.0.1:8765/mentor' => Http::response([
            'text' => 'Quel moment précis vous a permis de comprendre l’inquiétude du parent ?',
            'action' => 'https://attaquant.example/compte',
        ])]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $first = $this->ask('Ce parent est inquiet pour son enfant.')->assertOk()
            ->assertJsonPath('messages.1.mode', 'local')->assertJsonPath('messages.1.actions', []);
        $this->ask('La famille veut un résultat garanti.', ['thread' => $first->json('id'), 'revision' => 1])->assertOk();
        Http::assertSent(fn (Request $request) => count($request['history']) === 2
            && ! isset($request['user_id']) && ! isset($request['email'])
            && ! str_contains($request->body(), $user->email));
    }

    public function test_invalid_or_unavailable_model_falls_back_explicitly(): void
    {
        config(['agents.mentor_driver' => 'local', 'agents.router' => 'local']);
        Http::fake(['127.0.0.1:8765/*' => Http::response(['agent' => 'inventé', 'text' => ['invalide']])]);
        $this->actingAs(User::factory()->create());
        $this->ask('Bonjour mentor')->assertOk()->assertJsonPath('messages.1.mode', 'scripted')
            ->assertJsonPath('messages.1.fallback', true);
    }

    public function test_ambiguous_routing_accepts_only_a_known_agent(): void
    {
        config(['agents.router' => 'local']);
        Http::fake(['127.0.0.1:8765/route' => Http::response(['agent' => 'documentaliste', 'intent' => 'question_document'])]);
        $this->actingAs(User::factory()->create());
        $this->ask('Bonjour, pouvez-vous m’aider ?')->assertOk()->assertJsonPath('messages.1.agent', 'documentaliste');
        Http::assertSentCount(1);
    }

    public function test_other_accounts_cannot_resume_or_erase_a_thread(): void
    {
        $this->actingAs(User::factory()->create());
        $first = $this->ask('Un parent est en colère.')->assertOk();
        $this->actingAs(User::factory()->create());
        $this->get('/mentor')->assertInertia(fn (AssertableInertia $page) => $page->where('thread', null));
        $this->ask('Une question.', ['thread' => $first->json('id'), 'revision' => 1])->assertNotFound();
        $this->deleteJson('/mentor/conversation', ['thread' => $first->json('id'), 'revision' => 1])->assertNotFound();
    }

    public function test_stale_tabs_and_double_submissions_do_not_overwrite_the_exchange(): void
    {
        $this->actingAs(User::factory()->create());
        $first = $this->ask('Un parent est inquiet.')->assertOk();
        $this->ask('Requête ancienne.', ['thread' => $first->json('id')])->assertConflict();
        $this->ask('Deuxième envoi depuis un onglet initial.')->assertConflict();
        $this->deleteJson('/mentor/conversation', ['thread' => $first->json('id'), 'revision' => 0])->assertConflict();
        $this->assertCount(2, AssistantThread::sole()->messages);
    }

    public function test_a_reply_in_flight_does_not_restore_a_deleted_conversation(): void
    {
        config(['agents.mentor_driver' => 'local']);
        $this->actingAs(User::factory()->create());
        Http::fake(function () {
            AssistantThread::where('channel', 'orchestrateur')->delete();

            return Http::response(['text' => 'Que voudriez-vous essayer lors de la prochaine séance ?', 'action' => null]);
        });
        $this->ask('Un parent est inquiet.')->assertConflict();
        $this->assertDatabaseCount('assistant_threads', 0);
    }

    public function test_reset_does_not_delete_library_or_workshop_conversations(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        AssistantThread::current($user->id, null);
        $first = $this->ask('Un parent est inquiet.')->assertOk();
        $this->deleteJson('/mentor/conversation', ['thread' => $first->json('id'), 'revision' => 1])->assertOk();
        $this->assertDatabaseCount('assistant_threads', 1);
        $this->assertSame('bibliotheque', AssistantThread::sole()->channel);
    }

    public function test_expired_conversations_are_hidden_and_purged(): void
    {
        $user = User::factory()->create();
        $old = AssistantThread::current($user->id, null, 'orchestrateur');
        DB::table('assistant_threads')->where('id', $old->id)->update(['updated_at' => now()->subDays(31)]);
        $this->actingAs($user)->get('/mentor')->assertInertia(fn (AssertableInertia $page) => $page->where('thread', null));
        $this->ask('Bonjour mentor')->assertOk()->assertJsonPath('revision', 1);
        $this->artisan('cap:purge-simulations')->assertSuccessful();
        $this->assertDatabaseMissing('assistant_threads', ['id' => $old->id]);
    }

    public function test_disabled_modules_are_not_offered_as_actions(): void
    {
        config(['coach.enabled' => false, 'simulation.enabled' => false]);
        $this->actingAs(User::factory()->create());
        $this->ask('Un parent est inquiet')->assertOk()->assertJsonCount(1, 'messages.1.actions')
            ->assertJsonPath('messages.1.actions.0.href', '/formation');
    }

    public function test_no_source_or_uncited_generation_never_becomes_a_documentary_answer(): void
    {
        config(['knowledge.answer_driver' => 'local']);
        $this->actingAs(User::factory()->create());
        $first = $this->ask('Que dit mon cours sur la dérivée du produit ?')->assertOk()
            ->assertJsonPath('messages.1.mode', 'extractive')->assertJsonPath('messages.1.sources', []);
        Http::assertNothingSent();
        $this->post('/bibliotheque/documents', ['text' => "# Dérivée du produit\n\nLa dérivée du produit de u et v est u'v + uv'."]);
        Http::fake(['127.0.0.1:8765/rag' => Http::response(['answer' => 'Une réponse inventée sans citation valide [99].', 'citations' => [99], 'latex' => null])]);
        $this->ask('Que dit mon cours sur la dérivée du produit ?', ['thread' => $first->json('id'), 'revision' => 1])->assertOk()
            ->assertJsonPath('messages.3.mode', 'extractive')->assertJsonPath('messages.3.fallback', true);
    }
}
