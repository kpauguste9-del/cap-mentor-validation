<?php

namespace App\Services;

use App\Services\Knowledge\Assistant;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Laravel choisit le domaine et les seules actions permises ; le modèle rédige. */
class AgentOrchestrator
{
    public function __construct(private MentorEngine $engine, private Assistant $documents) {}

    /**
     * @param  list<array<string, mixed>>  $history
     * @return array<string, mixed>
     */
    public function reply(int $userId, string $question, string $context, array $history, ?string $choice = null): array
    {
        $agent = $choice ?? $this->route($question, $context, $history);
        // Ne pas mélanger les sources et les récits personnels entre les deux domaines.
        $history = array_values(array_filter($history, fn ($line) => ($line['agent'] ?? null) === $agent));
        $plainHistory = array_map(fn ($line) => ['role' => $line['role'], 'text' => $line['text']], $history);
        if ($agent === 'documentaliste') {
            $reply = $this->documents->reply($userId, $question, $plainHistory);
            $reply['actions'] = [
                ['key' => 'bibliotheque', 'label' => 'Ouvrir ma bibliothèque', 'href' => '/bibliotheque'],
                ['key' => 'atelier', 'label' => 'Préparer une fiche', 'href' => '/atelier'],
            ];

            return $reply + ['agent' => $agent];
        }

        $actions = $this->actions($question);
        if (config('eef.enabled')) {
            return app(Eef\Assistant::class)->reply($question, $plainHistory) + ['actions' => $actions];
        }
        $reply = $this->scripted($question, $history);
        if (config('agents.mentor_driver') === 'local') {
            try {
                $result = $this->engine->request('mentor', [
                    'message' => $question,
                    'history' => array_slice($plainHistory, -4),
                    'actions' => array_map(fn ($action) => array_intersect_key($action, array_flip(['key', 'label'])), $actions),
                ])->json();
                abort_if(! is_array($result) || Validator::make($result, [
                    'text' => ['required', 'string', 'min:20', 'max:700'],
                    'action' => ['nullable', 'string', 'max:60'],
                ])->fails(), 502);
                $reply = ['text' => $result['text'], 'mode' => 'local', 'fallback' => false];
                if (isset($result['action'])) {
                    // Le modèle ne peut ni inventer une URL ni déclencher une action.
                    $actions = array_values(array_filter($actions, fn ($action) => $action['key'] === $result['action']));
                }
            } catch (HttpExceptionInterface) {
                $reply['fallback'] = true;
            }
        }

        return $reply + ['role' => 'assistant', 'agent' => $agent, 'sources' => [], 'actions' => $actions];
    }

    /** @param list<array<string, mixed>> $history */
    private function route(string $question, string $context, array $history): string
    {
        $text = $this->normalized($question);
        if (config('eef.enabled') && preg_match('/\beef\b|metacogn|autoregul/', $text) && ! in_array($context, ['atelier', 'bibliotheque'], true)) {
            return 'mentor';
        }
        if (config('eef.enabled') && ! in_array($context, ['atelier', 'bibliotheque'], true) && ! preg_match('/mes? (documents|cours|fiches)|bibliotheque|latex|derivee|integrale|equation|formule|theoreme|probabilit/', $text)) {
            return 'mentor';
        }
        $scores = [];
        foreach (config('agents.cues') as $agent => $cues) {
            $scores[$agent] = count(array_filter($cues, fn ($cue) => preg_match('/\b'.preg_quote(trim($cue), '/').'/u', $text) === 1));
        }
        $hint = config('agents.contexts.'.$context);
        if ($scores['mentor'] !== $scores['documentaliste']) {
            $best = $scores['mentor'] > $scores['documentaliste'] ? 'mentor' : 'documentaliste';
        } else {
            $previous = collect($history)->reverse()->first(fn ($line) => ($line['role'] ?? '') === 'assistant');
            $best = $hint ?? ($scores['documentaliste'] > 0 ? 'documentaliste' : ($previous['agent'] ?? 'mentor'));
        }
        $ambiguous = abs($scores['mentor'] - $scores['documentaliste']) <= 1;
        if (config('agents.router') === 'local' && $ambiguous) {
            try {
                $decision = $this->engine->request('route', [
                    'message' => $question, 'context' => $context, 'hint' => $best,
                ])->json();
                if (is_array($decision) && in_array($decision['agent'] ?? null, ['mentor', 'documentaliste'], true)) {
                    return $decision['agent'];
                }
            } catch (HttpExceptionInterface) {
                // Les règles continuent de fonctionner si le moteur est arrêté.
            }
        }

        return $best;
    }

    /** @return list<array{key: string, label: string, href: string}> */
    private function actions(string $question): array
    {
        $actions = [];
        if (config('coach.enabled')) {
            $actions[] = ['key' => 'coach', 'label' => 'Prendre du recul avec le coach', 'href' => '/coach'];
        }
        if (config('simulation.enabled')) {
            $text = $this->normalized($question);
            $topic = null;
            foreach (config('agents.mentor_topics') as $key => $cues) {
                if (array_any($cues, fn ($cue) => str_contains($text, trim($cue)))) {
                    $topic = $key;
                    break;
                }
            }
            $actions[] = ['key' => 'simulation', 'label' => 'M’entraîner sur une situation',
                'href' => '/simulation'.($topic ? '?scenario='.rawurlencode($topic) : '')];
        }
        $actions[] = ['key' => 'formation', 'label' => 'Explorer ma formation', 'href' => '/formation'];

        return $actions;
    }

    /**
     * @param  list<array<string, mixed>>  $history
     * @return array{text: string, mode: string, fallback: bool}
     */
    private function scripted(string $question, array $history): array
    {
        $text = $this->normalized($question);
        $reply = match (true) {
            str_contains($text, 'parent'), str_contains($text, 'famille'), str_contains($text, 'mere') => 'Avant de proposer une solution, cherchez ce qui préoccupe ce parent. Quelle phrase exacte vous a-t-il dite, et qu’avez-vous répondu ?',
            str_contains($text, 'retard'), str_contains($text, 'annul') => 'Vous pouvez commencer par reconnaître l’effet de ce changement pour la famille, puis convenir d’une suite précise. Qu’avez-vous pu leur dire jusqu’ici ?',
            str_contains($text, 'comprend'), str_contains($text, 'trop vite') => 'Invitez l’élève à montrer la dernière étape qu’il comprend, puis proposez un seul indice. Qu’a-t-il pu faire seul lors de votre dernière séance ?',
            str_contains($text, 'motiv'), str_contains($text, 'confiance'), str_contains($text, 'decourag') => 'Une première réussite accessible peut aider l’élève à reprendre confiance. Quel moment précis vous a montré son découragement ?',
            count($history) > 0 => 'Revenons à ce moment concret : que garderiez-vous de votre réaction, et quel petit changement aimeriez-vous essayer lors de la prochaine séance ?',
            default => 'Je peux vous aider à revenir sur une séance, préparer un échange avec une famille ou retrouver un passage dans vos documents. Quelle situation souhaitez-vous travailler aujourd’hui ?',
        };

        return ['text' => $reply, 'mode' => 'scripted', 'fallback' => false];
    }

    private function normalized(string $text): string
    {
        return Str::ascii(mb_strtolower($text));
    }
}
