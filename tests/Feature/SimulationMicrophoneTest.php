<?php

namespace Tests\Feature;

use App\Models\MentorSimulation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SimulationMicrophoneTest extends TestCase
{
    use RefreshDatabase;

    private function audio(): UploadedFile
    {
        $pcm = str_repeat("\0\x10", 16000);
        $wav = 'RIFF'.pack('V', 36 + strlen($pcm)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16).'data'.pack('V', strlen($pcm)).$pcm;

        return UploadedFile::fake()->createWithContent('speech.wav', $wav);
    }

    public function test_text_mode_blocks_audio_even_if_old_microphone_flag_is_enabled(): void
    {
        config(['simulation.enabled' => true, 'simulation.microphone_enabled' => true, 'simulation.teacher_input_mode' => 'text']);
        Http::preventStrayRequests();
        Http::fake();
        $run = $this->actingAs(User::factory()->create())->postJson('/simulation', ['character' => 'nadia'])->json();
        $this->post('/simulation/'.$run['id'].'/transcription', ['audio' => $this->audio(), 'language' => 'fr'])
            ->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_only_owner_can_transcribe_and_it_does_not_send_a_turn(): void
    {
        config(['simulation.enabled' => true, 'simulation.microphone_enabled' => true, 'simulation.teacher_input_mode' => 'voice', 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:8765/transcribe' => Http::response(['text' => 'Je vous écoute.'])]);
        $owner = User::factory()->create();
        $run = $this->actingAs($owner)->postJson('/simulation', ['character' => 'nadia'])->json();
        $path = '/simulation/'.$run['id'].'/transcription';
        $this->post($path, ['audio' => $this->audio(), 'language' => 'fr'])->assertOk()->assertJsonPath('text', 'Je vous écoute.')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertCount(1, MentorSimulation::find($run['id'])->messages);
        $this->assertSame(0, MentorSimulation::find($run['id'])->revision);
        Http::assertSent(fn ($request) => $request['language'] === 'fr' && str_starts_with(base64_decode($request['audio']), 'RIFF'));
        $this->actingAs(User::factory()->create())->post($path, ['audio' => $this->audio(), 'language' => 'fr'])->assertNotFound();
        Http::assertSentCount(1);
        $this->actingAs($owner);
        config(['simulation.microphone_enabled' => false]);
        $this->post($path, ['audio' => $this->audio(), 'language' => 'fr'])->assertStatus(503);
        Http::assertSentCount(1);
    }

    public function test_files_limits_completed_sessions_and_bad_engine_results_are_rejected(): void
    {
        config(['simulation.enabled' => true, 'simulation.microphone_enabled' => true, 'simulation.teacher_input_mode' => 'voice', 'simulation.engine_token' => str_repeat('x', 32)]);
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:8765/transcribe' => Http::response(['text' => ''])]);
        $run = $this->actingAs(User::factory()->create())->postJson('/simulation', ['character' => 'nadia'])->json();
        $path = '/simulation/'.$run['id'].'/transcription';
        $this->postJson($path, ['language' => 'fr'])->assertUnprocessable();
        $this->post($path, ['audio' => UploadedFile::fake()->create('large.wav', 800, 'audio/wav'), 'language' => 'fr'], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post($path, ['audio' => UploadedFile::fake()->createWithContent('other.txt', 'hello'), 'language' => 'fr'], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post($path, ['audio' => $this->audio(), 'language' => 'fr'])->assertStatus(503);
        MentorSimulation::find($run['id'])->update(['review' => ['criteria' => []]]);
        $this->post($path, ['audio' => $this->audio(), 'language' => 'fr'])->assertStatus(409);
        Http::assertSentCount(1);
    }
}
