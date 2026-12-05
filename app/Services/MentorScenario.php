<?php

namespace App\Services;

use App\Models\CoachConversation;
use App\Models\MentorFeedback;
use App\Models\MentorSimulation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Génère des situations d'entraînement privées.
 *
 * Ordre des sources pour choisir la compétence travaillée :
 * 1. un retour de l'équipe pédagogique non encore utilisé (jamais montré au professeur) ;
 * 2. le geste retenu par le coach réflexif ou le critère sans citation du bilan ;
 * 3. la compétence du scénario joué.
 *
 * Les cadres de génération viennent de la banque terrain (config/field_scenarios.php),
 * tirée des retours des familles. Si la génération échoue, une situation de cette
 * banque correspondant à la même compétence est proposée à la place.
 */
class MentorScenario
{
    public const FOCUS = [
        'ecoute' => ['Écoute et reformulation', ['premier appel après une interruption', 'désaccord sur les attentes', 'appel après une séance difficile']],
        'clarte' => ['Clarté et précision', ['restitution d’un progrès concret', 'explication d’une méthode inconnue', 'comparaison de deux observations']],
        'suite' => ['Prochaine étape concrète', ['décision avant la deuxième séance', 'révision d’un objectif sur deux semaines', 'ajustement d’un plan après un imprévu']],
    ];

    /**
     * Situation de la banque terrain prête à jouer, ou null si la clé est inconnue.
     *
     * @return array<string, mixed>|null
     */
    public static function fieldCard(string $key): ?array
    {
        $card = config('field_scenarios.scenarios.'.$key);
        if (! is_array($card)) {
            return null;
        }

        return Arr::only($card, ['title', 'name', 'role', 'scenario', 'persona', 'opening', 'success', 'focus', 'voice', 'emotion', 'theme'])
            + ['focus_label' => self::FOCUS[$card['focus']][0], 'setting' => 'terrain:'.$key, 'field' => $key];
    }

    public function __construct(private MentorEngine $engine) {}

    public function suggest(MentorSimulation $run): MentorSimulation
    {
        if ($run->next_scenario !== null) {
            return $run;
        }

        $feedback = $this->pendingFeedback($run->user_id);
        $focus = $feedback ? $this->feedbackFocus($feedback) : $this->focus($run);
        $card = $this->card($run->user_id, $focus, $feedback, [
            $run->scenario_card['scenario'] ?? config('simulation.characters.'.$run->character.'.scenario'),
        ]);

        $run->next_scenario = $card;
        MentorSimulation::whereKey($run->id)->where('expires_at', '>', now())
            ->whereNull('next_scenario')->update($run->getDirty());

        $run->refresh();
        abort_if($run->next_scenario === null || $run->expires_at->isPast(), 409, 'La simulation a expiré.');
        if ($feedback && ($run->next_scenario['setting'] ?? null) === $card['setting']) {
            $this->markUsed($feedback);
        }

        return $run;
    }

    /**
     * Crée la simulation proposée à la fin d'un échange avec le coach.
     */
    public function launchFromCoach(CoachConversation $conversation): MentorSimulation
    {
        $existing = $this->coachSimulation($conversation);
        if ($existing) {
            return $existing;
        }

        $focus = $conversation->synthesis['focus'] ?? 'ecoute';
        $feedback = $this->pendingFeedback($conversation->user_id, $focus);
        $card = $this->card($conversation->user_id, $focus, $feedback, []);
        $simulation = MentorSimulation::create([
            'user_id' => $conversation->user_id,
            'character' => $card['voice'],
            'scenario_card' => $card,
            'revision' => 0,
            'messages' => [['role' => 'assistant', 'text' => $card['opening'], 'emotion' => 'reserved']],
            'expires_at' => now()->addDays(max(1, config('simulation.retention_days'))),
        ]);

        $linked = CoachConversation::whereKey($conversation->id)->whereNull('simulation_id')
            ->update(['simulation_id' => $simulation->id]);
        if ($linked !== 1) {
            // Une autre requête a déjà lancé la situation : on conserve la sienne.
            $simulation->delete();

            return $this->coachSimulation($conversation->refresh()) ?? abort(409, 'La situation a expiré.');
        }
        if ($feedback) {
            $this->markUsed($feedback);
        }

        return $simulation;
    }

    private function coachSimulation(CoachConversation $conversation): ?MentorSimulation
    {
        return $conversation->simulation_id === null ? null
            : MentorSimulation::where('user_id', $conversation->user_id)->where('expires_at', '>', now())
                ->find($conversation->simulation_id);
    }

    /**
     * @param  list<string|null>  $exclude
     * @return array<string, mixed>
     */
    private function card(int $userId, string $focus, ?MentorFeedback $feedback, array $exclude): array
    {
        $label = self::FOCUS[$focus][0];
        $settings = config('field_scenarios.settings.'.$focus) ?: self::FOCUS[$focus][1];
        $recent = MentorSimulation::where('user_id', $userId)->where('expires_at', '>', now())
            ->where(fn ($query) => $query->whereNotNull('scenario_card')->orWhereNotNull('next_scenario'))
            ->latest()->limit(12)->get()
            ->flatMap(fn (MentorSimulation $item) => array_filter([$item->scenario_card, $item->next_scenario]));
        $used = $recent->pluck('setting')->all();
        $setting = $feedback->setting
            ?? Arr::first(array_diff($settings, $used))
            ?? $settings[count(array_intersect($settings, $used)) % count($settings)];
        $previous = $recent->pluck('title')->merge($recent->pluck('scenario'))->merge($exclude)
            ->filter()->map(fn (string $value) => $this->normalized($value))->all();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $result = $this->engine->request('scenario', [
                    'focus' => $focus,
                    'setting' => $setting,
                    'variation' => $attempt,
                    'recent_titles' => $recent->pluck('title')->unique()->take(3)->values()->all(),
                ])->json();
            } catch (HttpExceptionInterface) {
                // Moteur arrêté ou indisponible : la banque terrain prend le relais.
                break;
            }
            if (! is_array($result)) {
                continue;
            }
            $validator = Validator::make($result, [
                'title' => 'required|string|min:8|max:90',
                'name' => 'required|string|max:40',
                'role' => 'required|string|max:65',
                'scenario' => 'required|string|min:25|max:500',
                'persona' => 'required|string|min:15|max:1000',
                'opening' => 'required|string|min:15|max:420',
                'success' => 'required|string|min:15|max:220',
                'focus' => ['required', Rule::in([$focus])],
                'voice' => ['required', Rule::in(['nadia', 'yassine'])],
            ]);
            if ($validator->fails()) {
                continue;
            }
            $card = $validator->validated();
            if (in_array($this->normalized($card['title']), $previous, true)
                || in_array($this->normalized($card['scenario']), $previous, true)) {
                continue;
            }

            return $card + ['focus_label' => $label, 'setting' => $setting];
        }

        return $this->fieldFallback($focus, array_values(array_filter($recent->pluck('field')->all(), 'is_string')));
    }

    /**
     * Situation de la banque terrain pour la compétence, en évitant celles jouées récemment.
     *
     * @param  list<string>  $played
     * @return array<string, mixed>
     */
    private function fieldFallback(string $focus, array $played): array
    {
        /** @var array<string, array{focus: string}> $bank */
        $bank = config('field_scenarios.scenarios', []);
        $keys = array_keys(array_filter($bank, fn (array $card) => $card['focus'] === $focus));
        abort_if($keys === [], 502, 'Aucune situation n’a pu être préparée. Choisissez une situation du catalogue.');
        $fresh = array_values(array_diff($keys, $played));
        $key = $fresh[0] ?? $keys[count($played) % count($keys)];

        return (array) self::fieldCard($key);
    }

    private function pendingFeedback(int $userId, ?string $focus = null): ?MentorFeedback
    {
        /** @var array<string, array{focus: string}> $catalog */
        $catalog = config('coach.gestures');
        $gestures = $focus === null ? null : array_keys(array_filter(
            $catalog,
            fn (array $gesture) => $gesture['focus'] === $focus,
        ));

        return MentorFeedback::where('teacher_id', $userId)->whereNull('used_at')
            ->when($gestures !== null, fn ($query) => $query->whereIn('gesture', $gestures))
            ->oldest()->orderBy('id')->first();
    }

    private function feedbackFocus(MentorFeedback $feedback): string
    {
        return config('coach.gestures.'.$feedback->gesture.'.focus', 'ecoute');
    }

    private function markUsed(MentorFeedback $feedback): void
    {
        MentorFeedback::whereKey($feedback->id)->whereNull('used_at')->update(['used_at' => now()]);
    }

    private function focus(MentorSimulation $run): string
    {
        $rows = $run->review['criteria'] ?? [];
        $criteria = is_array($rows) ? array_column($rows, null, 'key') : [];
        foreach (array_keys(self::FOCUS) as $key) {
            if (blank($criteria[$key]['quote'] ?? null)) {
                return $key;
            }
        }

        return $run->scenario_card['focus'] ?? 'suite';
    }

    private function normalized(string $value): string
    {
        return Str::slug($value);
    }
}
