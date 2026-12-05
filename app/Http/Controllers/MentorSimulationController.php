<?php

namespace App\Http\Controllers;

use App\Models\MentorSimulation;
use App\Services\MentorEngine;
use App\Services\MentorScenario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class MentorSimulationController extends Controller
{
    private const MAX_TURNS = 6;

    private function characters(): array
    {
        $cards = config('simulation.characters');
        if (config('group_simulation.enabled')) {
            $cards['group'] = config('group_simulation.card');
        }

        return $cards;
    }

    private function validateGroup(array $data, string $messageKey): void
    {
        $rules = [
            'state.version' => ['required', Rule::in(['group-v1'])],
            'state.turn' => 'required|integer|min:0|max:12',
            'state.goal' => ['required', Rule::in(array_keys(config('group_simulation.goals')))],
            'state.students' => 'required|array|size:3',
            'state.students.*.id' => ['required', 'distinct', Rule::in(['sami', 'yassine', 'ines'])],
            'state.students.*.name' => 'required|string|max:40',
            'state.students.*.role' => 'required|string|max:100',
            'state.students.*.voice' => ['required', Rule::in(['sami', 'yassine', 'nadia'])],
            'state.students.*.idle' => 'required|integer|between:0,12',
            'state.students.*.interventions' => 'required|integer|between:0,13',
            'state.address' => ['required', Rule::in(['all', 'sami', 'yassine', 'ines'])],
            'state.last_speaker' => ['present', 'nullable', Rule::in(['sami', 'yassine', 'ines'])],
            'state.last_action' => 'present|nullable|string|max:50',
            'state.last_teacher' => 'required|array|size:4',
            'state.last_teacher.*' => 'required|numeric|between:0,1',
            'state.distractions' => 'required|integer|between:0,2',
            'state.events' => 'present|array|max:12',
            'state.students.*.understanding' => 'required|numeric|between:0,1',
            'state.students.*.engagement' => 'required|numeric|between:0,1',
            'state.students.*.confidence' => 'required|numeric|between:0,1',
            'state.students.*.frustration' => 'required|numeric|between:0,1',
            $messageKey.'.role' => ['required', Rule::in(['assistant'])],
            $messageKey.'.speaker' => ['required', Rule::in(['sami', 'yassine', 'ines', 'group'])],
            $messageKey.'.text' => 'required|string|min:1|max:1000',
            $messageKey.'.emotion' => ['required', Rule::in(['reserved', 'worried', 'open'])],
        ];
        abort_if(Validator::make($data, $rules)->fails() || array_column($data['state']['students'] ?? [], 'id') !== ['sami', 'yassine', 'ines'], 503, 'La réponse du groupe est invalide. Votre texte est conservé.');
    }

    public function index(Request $request): InertiaResponse
    {
        $enabled = (bool) config('simulation.enabled');
        $active = $enabled
            ? MentorSimulation::where('user_id', $request->user()->id)
                ->where('expires_at', '>', now())->when(! config('group_simulation.enabled'), fn ($query) => $query->where('character', '!=', 'group'))->latest()->orderByDesc('id')->first()
            : null;

        return Inertia::render('simulation', [
            'enabled' => $enabled,
            'voiceEnabled' => (bool) config('simulation.voice_enabled'),
            'suggestedScenario' => array_key_exists((string) $request->query('scenario'), config('field_scenarios.scenarios', []))
                ? $request->query('scenario') : null,
            'characters' => array_map(
                fn (array $card) => Arr::only($card, ['name', 'role', 'scenario']),
                $this->characters(),
            ),
            'groupGoals' => config('group_simulation.goals'),
            'fieldScenarios' => array_map(
                fn (array $card) => Arr::only($card, ['title', 'name', 'role', 'scenario', 'theme', 'evidence', 'focus']),
                config('field_scenarios.scenarios', []),
            ),
            'active' => $active ? $this->state($active) : null,
        ]);
    }

    public function create(Request $request, MentorEngine $engine): JsonResponse
    {
        abort_unless(config('simulation.enabled'), 404);
        $cards = $this->characters();
        $data = $request->validate([
            'goal' => ['sometimes', Rule::in(array_keys(config('group_simulation.goals')))],
            'character' => ['required_without:scenario', Rule::in(array_keys($cards))],
            'scenario' => ['required_without:character', Rule::in(array_keys(config('field_scenarios.scenarios', [])))],
        ]);
        if (($data['character'] ?? null) === 'group' && ! isset($data['scenario'])) {
            $start = $engine->request('group/start', ['goal' => $data['goal'] ?? 'participation'])->json() ?? [];
            $this->validateGroup(is_array($start) ? $start : [], 'opening');
            abort_unless($start['state']['turn'] === 0, 503, 'Le groupe n’a pas pu être préparé.');
            $run = MentorSimulation::create([
                'user_id' => $request->user()->id, 'character' => 'group', 'group_state' => $start['state'],
                'revision' => 0, 'messages' => [$start['opening']],
                'expires_at' => now()->addDays(max(1, config('simulation.retention_days'))),
            ]);

            return response()->json($this->state($run), 201);
        }
        // Une situation terrain est jouée avec la voix et la carte figée de la banque.
        $field = isset($data['scenario']) ? MentorScenario::fieldCard($data['scenario']) : null;
        $card = $field ?? $cards[$data['character']];
        $run = MentorSimulation::create([
            'user_id' => $request->user()->id,
            'character' => $field['voice'] ?? $data['character'],
            'scenario_card' => $field,
            'revision' => 0,
            'review' => null,
            'messages' => [['role' => 'assistant', 'text' => $card['opening'], 'emotion' => $field['emotion'] ?? $card['initial_emotion']]],
            'expires_at' => now()->addDays(max(1, config('simulation.retention_days'))),
        ]);

        return response()->json($this->state($run), 201);
    }

    public function turn(Request $request, string $simulation, MentorEngine $engine): JsonResponse
    {
        $run = $this->owned($request, $simulation);
        $data = $request->validate(['revision' => 'required|integer|min:0', 'text' => 'required|string|max:1000', 'addressee' => ['sometimes', Rule::in(['all', 'sami', 'yassine', 'ines'])]]);
        $this->checkRevision($run, (int) $data['revision']);
        $messages = $run->messages;
        abort_unless(count($messages) < ($run->group_state ? config('group_simulation.max_turns') : self::MAX_TURNS) * 2 + 1, 409, 'La simulation est prête pour le bilan.');
        $messages[] = ['role' => 'user', 'text' => $data['text']] + ($run->group_state !== null ? ['addressee' => $data['addressee'] ?? 'all'] : []);
        if ($run->group_state !== null) {
            abort_unless(config('group_simulation.enabled'), 404);
            $result = $engine->request('group/turn', ['state' => $run->group_state, 'text' => $data['text'], 'addressee' => $data['addressee'] ?? 'all', 'messages' => $messages])->json();
            $this->validateGroup(is_array($result) ? $result : [], 'reply');
            abort_unless($result['state']['turn'] === $run->group_state['turn'] + 1, 503, 'L’état du groupe a changé. Réessayez.');
            $messages[] = $result['reply'];

            return response()->json($this->update($run, ['messages' => $messages, 'group_state' => $result['state']]));
        }
        $context = $this->context($run, $messages);
        $childJoins = $run->character === 'premier-contact' && count($messages) === 4;
        if ($childJoins) {
            $context['character'] = 'sami';
            $context['card'] = config('simulation.reference_child');
        }
        $result = $engine->request('turn', $context)->json();
        abort_unless(is_array($result) && is_string($result['text'] ?? null)
            && in_array($result['emotion'] ?? null, ['reserved', 'worried', 'open'], true), 502);
        $line = ['role' => 'assistant', 'text' => $result['text'], 'emotion' => $result['emotion']];
        if ($childJoins) {
            $line['speaker'] = 'sami';
        }
        $messages[] = $line;

        return response()->json($this->update($run, ['messages' => $messages]));
    }

    public function finish(Request $request, string $simulation, MentorEngine $engine): JsonResponse
    {
        $run = $this->owned($request, $simulation);
        $data = $request->validate(['revision' => 'required|integer|min:0']);
        $this->checkRevision($run, (int) $data['revision']);
        abort_unless(count($run->messages) >= 5, 422, 'Répondez au moins deux fois avant le bilan.');
        $review = $run->group_state !== null
            ? $engine->request('group/review', ['state' => $run->group_state, 'messages' => $run->messages])->json()
            : $engine->request('review', $this->context($run, $run->messages))->json();
        abort_unless(is_array($review) && is_array($review['criteria'] ?? null)
            && is_string($review['exercise'] ?? null), 502);

        return response()->json($this->update($run, ['review' => $review]));
    }

    public function suggest(Request $request, string $simulation, MentorScenario $scenarios): JsonResponse
    {
        $run = $this->owned($request, $simulation);
        abort_if($run->group_state !== null, 422, 'Choisissez une nouvelle séance de groupe depuis le catalogue.');
        abort_if($run->review === null, 409, 'Terminez la simulation pour obtenir une proposition.');

        return response()->json($this->state($scenarios->suggest($run)));
    }

    public function launchSuggestion(Request $request, string $simulation): JsonResponse
    {
        $run = $this->owned($request, $simulation);
        $card = $run->next_scenario;
        abort_if($card === null, 409, 'Générez d’abord une proposition.');

        $next = MentorSimulation::firstOrCreate(
            ['user_id' => $request->user()->id, 'source_simulation_id' => $run->id],
            [
                'character' => $card['voice'],
                'scenario_card' => $card,
                'revision' => 0,
                'messages' => [['role' => 'assistant', 'text' => $card['opening'], 'emotion' => 'reserved']],
                'expires_at' => now()->addDays(max(1, config('simulation.retention_days'))),
            ],
        );

        return response()->json($this->state($next), $next->wasRecentlyCreated ? 201 : 200);
    }

    public function transcribe(Request $request, string $simulation, MentorEngine $engine): JsonResponse
    {
        $run = $this->owned($request, $simulation);
        abort_unless(config('simulation.teacher_input_mode') === 'voice' && config('simulation.microphone_enabled'), 503, 'Les réponses du professeur sont uniquement écrites.');
        abort_if($run->review !== null || count($run->messages) >= self::MAX_TURNS * 2 + 1, 409, 'Cette simulation est terminée.');
        $data = $request->validate([
            'audio' => ['required', 'file', 'max:640', 'mimetypes:audio/wav,audio/x-wav,audio/wave,audio/vnd.wave'],
            'language' => ['required', Rule::in(['fr', 'en', 'ar', 'auto'])],
        ]);
        $response = $engine->request('transcribe', [
            'audio' => base64_encode($data['audio']->get()),
            'language' => $data['language'],
        ]);
        $text = $response->json('text');
        abort_unless(is_string($text) && mb_strlen(trim($text)) > 0 && mb_strlen($text) <= 1000, 503, 'Aucune transcription exploitable. Réessayez.');

        return response()->json(['text' => trim($text)])->header('Cache-Control', 'private, no-store');
    }

    public function audio(Request $request, string $simulation, int $message, MentorEngine $engine): Response
    {
        $run = $this->owned($request, $simulation);
        abort_unless(config('simulation.voice_enabled'), 503, 'La voix est désactivée. Les échanges écrits restent disponibles.');
        $line = $run->messages[$message] ?? null;
        abort_unless(($line['role'] ?? null) === 'assistant', 404);
        $voice = $run->group_state !== null ? config('group_simulation.voices.'.($line['speaker'] ?? 'group'), 'coach') : ($line['speaker'] ?? $run->character);
        $audio = $engine->request('audio', ['character' => $voice, 'text' => $line['text']]);
        abort_unless(str_starts_with($audio->body(), 'RIFF') && substr($audio->body(), 8, 4) === 'WAVE', 502);

        return response($audio->body(), 200, ['Content-Type' => 'audio/wav', 'Cache-Control' => 'private, no-store']);
    }

    public function destroy(Request $request, string $simulation): Response
    {
        $this->owned($request, $simulation)->delete();

        return response()->noContent();
    }

    private function owned(Request $request, string $id): MentorSimulation
    {
        abort_unless(config('simulation.enabled'), 404);

        return MentorSimulation::where('user_id', $request->user()->id)
            ->where('expires_at', '>', now())->findOrFail($id);
    }

    private function checkRevision(MentorSimulation $run, int $revision): void
    {
        abort_unless($run->revision === $revision && $run->review === null, 409, 'Simulation modifiée. Rechargez la page.');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function update(MentorSimulation $run, array $changes): array
    {
        $previous = $run->revision;
        $run->fill($changes + ['revision' => $previous + 1]);
        // The model serializes encrypted attributes before the conditional SQL update.
        $updated = MentorSimulation::whereKey($run->id)->where('revision', $previous)
            ->where('expires_at', '>', now())->update($run->getDirty());
        abort_unless($updated === 1, 409, 'Simulation modifiée. Rechargez la page.');

        return $this->state($run);
    }

    /**
     * @param  list<array{role: string, text: string, emotion?: string, speaker?: string}>  $messages
     * @return array<string, mixed>
     */
    private function context(MentorSimulation $run, array $messages): array
    {
        return [
            'character' => $run->character,
            'card' => Arr::only($run->scenario_card ?? config('simulation.characters.'.$run->character),
                ['name', 'scenario', 'persona', 'focus', 'success']),
            'messages' => $messages,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function state(MentorSimulation $run): array
    {
        $publicFields = ['name', 'role', 'scenario', 'title', 'focus_label', 'success'];

        return $run->only(['id', 'character', 'revision', 'messages', 'review']) + [
            'group' => $run->group_state,
            'maxTurns' => $run->group_state !== null ? config('group_simulation.max_turns') : self::MAX_TURNS,
            'scenario' => $run->scenario_card ? Arr::only($run->scenario_card, $publicFields) : null,
            'suggestion' => $run->next_scenario ? Arr::only($run->next_scenario, $publicFields) : null,
        ];
    }
}
