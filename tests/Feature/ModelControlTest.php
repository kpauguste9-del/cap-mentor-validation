<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class ModelControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_controls_require_authentication_and_verification(): void
    {
        $this->getJson('/modele/etat')->assertUnauthorized();
        $this->postJson('/modele/activer')->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())->getJson('/modele/etat')->assertForbidden();
        $this->postJson('/modele/activer')->assertForbidden();
    }

    public function test_health_reports_real_engine_state_without_secrets(): void
    {
        config(['simulation.engine_token' => str_repeat('s', 40), 'simulation.allow_local_activation' => true]);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:8765/health' => Http::response(['status' => 'ok', 'backend' => 'gemini', 'model' => 'test', 'voice' => true])]);
        $this->actingAs(User::factory()->create())->getJson('/modele/etat')->assertOk()
            ->assertExactJson(['active' => true, 'voice' => true, 'backend' => 'gemini', 'model' => 'test', 'canActivate' => true]);
    }

    public function test_stopped_engine_can_be_started_with_only_the_fixed_service(): void
    {
        config(['simulation.engine_token' => str_repeat('s', 40), 'simulation.allow_local_activation' => true]);
        Http::fake(['*' => Http::failedConnection()]);
        Process::fake();
        $this->actingAs(User::factory()->create())->getJson('/modele/etat')->assertOk()->assertJsonPath('active', false);
        $this->postJson('/modele/activer', ['service' => 'ignored', 'model' => 'ignored'])->assertAccepted()->assertJsonPath('starting', true);
        Process::assertRan(fn ($process) => $process->command === ['systemctl', '--user', 'start', '--no-block', 'cap-mentor-engine.service']);
    }

    public function test_activation_can_be_disabled_and_start_failure_is_explained(): void
    {
        Process::fake(['*' => Process::result(exitCode: 1)]);
        config(['simulation.allow_local_activation' => false]);
        $this->actingAs(User::factory()->create())->postJson('/modele/activer')->assertForbidden();
        Process::assertNothingRan();
        config(['simulation.allow_local_activation' => true]);
        $this->postJson('/modele/activer')->assertStatus(503);
    }
}
