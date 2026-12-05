<?php

namespace App\Http\Controllers;

use App\Models\AssistantThread;
use App\Models\User;
use App\Services\AgentOrchestrator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AgentController extends Controller
{
    public function index(Request $request): Response
    {
        $thread = $this->threads($request)->latest('updated_at')->first();

        return Inertia::render('mentor', [
            'thread' => $thread ? $this->state($thread) : null,
            'personas' => config('agents.personas'),
            'eef' => config('eef.enabled') ? ['documents' => DB::table('eef_documents')->count(), 'passages' => DB::table('eef_chunks')->count()] : null,
        ]);
    }

    public function ask(Request $request, AgentOrchestrator $agent): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:1500'],
            'thread' => ['nullable', 'uuid'],
            'revision' => ['required', 'integer', 'min:0'],
            'context' => ['sometimes', Rule::in(['tableau', 'bibliotheque', 'atelier', 'coach', 'simulation'])],
            'agent' => ['nullable', Rule::in(['mentor', 'documentaliste'])],
        ]);
        $thread = DB::transaction(function () use ($request, $data): AssistantThread {
            // Sérialise seulement la création. Aucun appel réseau dans la transaction.
            User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (isset($data['thread'])) {
                return $this->threads($request)->whereKey($data['thread'])->firstOrFail();
            }
            $thread = $this->threads($request)->latest('updated_at')->first();
            abort_if($thread && $thread->revision > 0, 409, 'La conversation a changé. Rechargez-la avant de continuer.');

            return $thread ?? AssistantThread::create([
                'user_id' => $request->user()->id, 'project_id' => null,
                'channel' => 'orchestrateur', 'messages' => [],
            ])->refresh();
        });
        abort_unless($thread->revision === (int) $data['revision'], 409, 'La conversation a changé. Rechargez-la avant de continuer.');
        $reply = $agent->reply($request->user()->id, trim($data['question']), $data['context'] ?? 'tableau', $thread->messages, $data['agent'] ?? null);
        abort_unless($thread->recordAtRevision((int) $data['revision'],
            ['role' => 'user', 'text' => trim($data['question']), 'agent' => $reply['agent']], $reply,
        ), 409, 'La conversation a été modifiée ou supprimée. Votre texte est conservé ; rechargez-la.');

        return response()->json($this->state($thread));
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate(['thread' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0']]);
        $thread = $this->threads($request)->whereKey($data['thread'])->firstOrFail();
        abort_unless($this->threads($request)->whereKey($thread->id)->where('revision', $data['revision'])->delete(),
            409, 'La conversation a changé. Rechargez-la avant de la supprimer.');

        return response()->json(['ok' => true]);
    }

    /** @return Builder<AssistantThread> */
    private function threads(Request $request): Builder
    {
        return AssistantThread::where('user_id', $request->user()->id)->where('channel', 'orchestrateur')
            ->where('updated_at', '>', now()->subDays(max(1, (int) config('agents.retention_days'))));
    }

    /** @return array{id: string, revision: int, messages: list<array<string, mixed>>} */
    private function state(AssistantThread $thread): array
    {
        return ['id' => $thread->id, 'revision' => $thread->revision, 'messages' => $thread->messages];
    }
}
