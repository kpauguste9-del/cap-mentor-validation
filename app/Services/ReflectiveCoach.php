<?php

namespace App\Services;

use App\Models\CoachConversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Conduit l'entretien réflexif. Laravel décide de l'étape, du geste exploré et
 * de la question éditoriale. Le moteur local peut seulement reformuler cette
 * question. Toute réponse invalide ou absente revient au texte éditorial.
 *
 * Étapes : accueil → moment → miroir → alternatives → synthese.
 */
class ReflectiveCoach
{
    public const STEPS = ['accueil', 'moment', 'miroir', 'alternatives', 'synthese'];

    public function __construct(private MentorEngine $engine) {}

    public function greeting(User $user): string
    {
        $hour = (int) now()->format('G');
        $hello = $hour >= 18 || $hour < 4 ? 'Bonsoir' : 'Bonjour';
        $first = Str::of($user->name)->trim()->before(' ')->limit(40, '')->toString();

        return trim($hello.' '.$first).'. Je suis votre coach Cap Mentor. Avant de parler pédagogie, comment s’est passée votre journée ?';
    }

    /**
     * Ajoute la réponse du professeur puis la prochaine intervention du coach.
     *
     * @return array<string, mixed> attributs modifiés
     */
    public function answer(CoachConversation $conversation, string $text): array
    {
        $messages = $conversation->messages;
        $messages[] = ['role' => 'user', 'text' => $text];
        $teacher = array_values(array_map(
            fn (array $line) => $line['text'],
            array_filter($messages, fn (array $line) => $line['role'] === 'user'),
        ));

        $changes = [];
        switch ($conversation->phase) {
            case 'accueil':
                $mood = $this->mood($text);
                $line = config('coach.acknowledgements.'.$mood).' '.config('coach.steps.moment');
                $changes['phase'] = 'moment';
                $messages[] = $this->say('moment', $line, $teacher);
                break;

            case 'moment':
                $gesture = $this->detectGesture($conversation->user_id, $teacher);
                $questions = config('coach.gestures.'.$gesture.'.questions');
                $explored = CoachConversation::where('user_id', $conversation->user_id)
                    ->where('gesture', $gesture)->whereKeyNot($conversation->id)->count();
                $label = config('coach.gestures.'.$gesture.'.label');
                $line = 'Regardons ce moment dans le miroir « '.$label.' ». '.$questions[$explored % count($questions)];
                $changes += ['phase' => 'miroir', 'gesture' => $gesture];
                $messages[] = $this->say('miroir', $line, $teacher);
                break;

            case 'miroir':
                $changes['phase'] = 'alternatives';
                $messages[] = $this->say('alternatives', config('coach.steps.alternatives'), $teacher);
                break;

            case 'alternatives':
                $gesture = $conversation->gesture ?? 'atmosphere';
                $card = config('coach.gestures.'.$gesture);
                $own = $this->ownWords($text);
                $synthesis = [
                    'gesture' => $gesture,
                    'label' => $card['label'],
                    'focus' => $card['focus'],
                    'try' => $card['try'],
                    'own' => $own,
                    'source' => $card['source'],
                ];
                $line = ($own !== '' ? 'Ce que vous souhaitez essayer, dans vos mots : « '.$own.' ». ' : '')
                    .'Le miroir « '.$card['label'].' » suggère aussi une piste : '.lcfirst($card['try'])
                    .' Gardez celle qui vous ressemble. '.config('coach.steps.closing');
                $changes += ['phase' => 'synthese', 'synthesis' => $synthesis];
                // La synthèse reste éditoriale : elle cite le professeur sans reformulation.
                $messages[] = ['role' => 'assistant', 'text' => $line];
                break;

            default:
                abort(409, 'Cet échange est terminé. Commencez une nouvelle conversation.');
        }

        return $changes + ['messages' => $messages];
    }

    public function mood(string $text): string
    {
        $normalized = $this->normalize($text);
        foreach (['difficile', 'positive'] as $mood) {
            foreach (config('coach.moods.'.$mood) as $cue) {
                if ($this->occurrences($normalized, $cue) > 0) {
                    return $mood;
                }
            }
        }

        return 'neutre';
    }

    /** @param list<string> $teacher */
    public function detectGesture(int $userId, array $teacher): string
    {
        $text = $this->normalize(implode(' ', $teacher));
        $scores = [];
        foreach (config('coach.gestures') as $key => $gesture) {
            $scores[$key] = 0;
            foreach ($gesture['cues'] as $cue) {
                $scores[$key] += $this->occurrences($text, $cue);
            }
        }
        $best = $scores === [] ? 0 : max($scores);
        if ($best > 0) {
            return (string) array_search($best, $scores, true);
        }

        $objective = DB::table('teacher_profiles')->where('user_id', $userId)->value('objective');

        return config('coach.objective_gestures.'.$objective, 'atmosphere');
    }

    /**
     * @param  list<string>  $teacher
     * @return array{role: string, text: string}
     */
    private function say(string $step, string $editorial, array $teacher): array
    {
        if (config('coach.driver') !== 'local') {
            return ['role' => 'assistant', 'text' => $editorial];
        }

        try {
            $result = $this->engine->request('coach', [
                'step' => $step,
                'question' => $editorial,
                'teacher' => array_slice($teacher, -3),
            ])->json();
        } catch (HttpExceptionInterface) {
            return ['role' => 'assistant', 'text' => $editorial];
        }

        $text = is_array($result) && is_string($result['text'] ?? null) ? trim($result['text']) : '';
        $valid = mb_strlen($text) >= 20 && mb_strlen($text) <= 500 && str_ends_with($text, '?');

        return ['role' => 'assistant', 'text' => $valid ? $text : $editorial];
    }

    private function ownWords(string $text): string
    {
        $sentence = Str::of($text)->squish()->explode('.')->map(fn ($part) => trim($part))
            ->first(fn ($part) => mb_strlen($part) >= 8) ?? '';

        return Str::limit($sentence, 220, '…');
    }

    /** Compte les mots ou expressions qui commencent par l'indice. */
    private function occurrences(string $text, string $cue): int
    {
        return (int) preg_match_all('/(?<![a-z])'.preg_quote($cue, '/').'/', $text);
    }

    private function normalize(string $text): string
    {
        return Str::of($text)->ascii()->lower()->replace(['’', "'"], ' ')->squish()->toString();
    }
}
