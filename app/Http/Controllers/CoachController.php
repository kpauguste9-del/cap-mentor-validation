<?php

namespace App\Http\Controllers;

use App\Models\CoachConversation;
use App\Services\MentorEngine;
use App\Services\MentorScenario;
use App\Services\ReflectiveCoach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CoachController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $enabled = (bool) config('coach.enabled');
        $active = $enabled
            ? CoachConversation::where('user_id', $request->user()->id)
                ->where('expires_at', '>', now())->latest()->orderByDesc('id')->first()
            : null;

        return Inertia::render('coach', [
            'enabled' => $enabled,
            'voice' => (bool) config('simulation.enabled') && (bool) config('simulation.voice_enabled'),
            'training' => (bool) config('simulation.enabled'),
            'steps' => count(ReflectiveCoach::STEPS) - 1,
            'active' => $active ? $this->state($active) : null,
        ]);
    }

    public function store(Request $request, ReflectiveCoach $coach): JsonResponse
    {
        abort_unless(config('coach.enabled'), 404);
        $conversation = CoachConversation::create([
            'user_id' => $request->user()->id,
            'revision' => 0,
            'phase' => 'accueil',
            'messages' => [['role' => 'assistant', 'text' => $coach->greeting($request->user())]],
            'expires_at' => now()->addDays(max(1, config('coach.retention_days'))),
        ]);

        return response()->json($this->state($conversation), 201);
    }

    public function reply(Request $request, string $conversation, ReflectiveCoach $coach): JsonResponse
    {
        $run = $this->owned($request, $conversation);
        $data = $request->validate([
            'revision' => 'required|integer|min:0',
            'text' => 'required|string|min:2|max:1500',
        ]);
        abort_unless($run->revision === (int) $data['revision'], 409, 'Conversation modifiée dans un autre onglet. Rechargez la page.');
        abort_if($run->phase === 'synthese', 409, 'Cet échange est terminé. Commencez une nouvelle conversation.');

        $previous = $run->revision;
        $run->fill($coach->answer($run, trim($data['text'])) + ['revision' => $previous + 1]);
        // Mise à jour conditionnelle : deux onglets ne peuvent pas avancer la même révision.
        $updated = CoachConversation::whereKey($run->id)->where('revision', $previous)
            ->where('expires_at', '>', now())->update($run->getDirty());
        abort_unless($updated === 1, 409, 'Conversation modifiée dans un autre onglet. Rechargez la page.');

        return response()->json($this->state($run));
    }

    public function train(Request $request, string $conversation, MentorScenario $scenarios): JsonResponse
    {
        $run = $this->owned($request, $conversation);
        abort_unless(config('simulation.enabled'), 404);
        abort_if($run->phase !== 'synthese', 409, 'Terminez d’abord l’échange avec le coach.');

        return response()->json(['simulation' => $scenarios->launchFromCoach($run)->id]);
    }

    public function audio(Request $request, string $conversation, int $message, MentorEngine $engine): Response
    {
        abort_unless(config('simulation.voice_enabled'), 503, 'La voix est désactivée. Les échanges écrits restent disponibles.');
        $run = $this->owned($request, $conversation);
        abort_unless(config('simulation.enabled'), 404);
        $line = $run->messages[$message] ?? null;
        abort_unless(($line['role'] ?? null) === 'assistant', 404);
        $audio = $engine->request('audio', ['character' => 'coach', 'text' => mb_substr($line['text'], 0, 420)]);
        abort_unless(str_starts_with($audio->body(), 'RIFF') && substr($audio->body(), 8, 4) === 'WAVE', 502);

        return response($audio->body(), 200, ['Content-Type' => 'audio/wav', 'Cache-Control' => 'private, no-store']);
    }

    public function destroy(Request $request, string $conversation): Response
    {
        $this->owned($request, $conversation)->delete();

        return response()->noContent();
    }

    private function owned(Request $request, string $id): CoachConversation
    {
        abort_unless(config('coach.enabled'), 404);

        return CoachConversation::where('user_id', $request->user()->id)
            ->where('expires_at', '>', now())->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function state(CoachConversation $run): array
    {
        return $run->only(['id', 'revision', 'phase', 'messages']) + [
            'step' => array_search($run->phase, ReflectiveCoach::STEPS, true),
            'mirror' => $run->gesture ? config('coach.gestures.'.$run->gesture.'.label') : null,
            'synthesis' => $run->synthesis ? Arr::only($run->synthesis, ['label', 'try', 'own', 'source']) : null,
            'simulation' => $run->simulation_id,
        ];
    }
}
