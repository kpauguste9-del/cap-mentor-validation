<?php

namespace App\Services\Knowledge;

use App\Services\Latex\LogReader;
use App\Services\MentorEngine;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Agent documentaire : répond uniquement à partir des passages retrouvés.
 *
 * Laravel choisit les passages, les numérote et vérifie chaque citation
 * renvoyée. En mode « extractive » (par défaut, sans fournisseur), l'agent
 * présente les passages tels quels et sait déjà convertir un passage en
 * LaTeX ou expliquer une erreur de compilation.
 */
class Assistant
{
    /** Commandes refusées dans un extrait proposé à l'insertion. */
    private const FORBIDDEN = '/\\\\(write18|immediate|openout|openin|input|include|directlua|luaexec|catcode|documentclass|usepackage|begin\{document\}|end\{document\})/';

    public function __construct(
        private KnowledgeBase $knowledge,
        private LatexConverter $latex,
        private MentorEngine $engine,
    ) {}

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @param  array{title: string, source: string}|null  $project
     * @param  list<int>|null  $documents
     * @return array{role: string, text: string, sources: list<array<string, mixed>>, latex: string|null, mode: string, errors?: list<array<string, mixed>>}
     */
    public function reply(int $userId, string $question, array $history = [], ?array $project = null, ?array $documents = null, ?string $compileLog = null): array
    {
        $diagnosis = $compileLog !== null ? LogReader::errors($compileLog) : null;
        $passages = $this->knowledge->search($userId, $question, $documents);
        $sources = array_map(fn ($p, $i) => [
            'n' => $i + 1,
            'chunk_id' => $p['id'],
            'document_id' => $p['document_id'],
            'title' => $p['title'],
            'heading' => $p['heading'],
            'excerpt' => $p['content'],
            'score' => $p['score'],
        ], $passages, array_keys($passages));

        if ($project && trim($project['source']) !== ''
            && (! str_contains($project['source'], '\\documentclass') || str_contains($project['source'], '\\begin{document}'))) {
            $body = $this->latex->toMarkdown($project['source']);
            $chunks = (new Chunker)->split($body);
            // La fiche courante est une source explicite, même pour une consigne sans mots du cours.
            $context = [];
            foreach (array_slice($chunks, 0, 3) as $index => $chunk) {
                $context[] = [
                    'n' => $index + 1, 'chunk_id' => null, 'document_id' => null,
                    'title' => 'Fiche ouverte — '.$project['title'],
                    'heading' => $chunk['heading'], 'excerpt' => $chunk['content'], 'score' => 1.0,
                ];
            }
            $sources = array_slice([...$context, ...$sources], 0, 8);
            foreach ($sources as $index => &$source) {
                $source['n'] = $index + 1;
            }
            unset($source);
        }

        if (config('knowledge.answer_driver') === 'local' && ($sources || $diagnosis !== null)) {
            try {
                return $this->generated($question, $history, $project, $sources, $diagnosis);
            } catch (HttpExceptionInterface) {
                // Moteur absent ou réponse invalide : repli sur les passages.
                return $this->extractive($question, $project, $sources, $diagnosis) + ['fallback' => true];
            }
        }

        return $this->extractive($question, $project, $sources, $diagnosis);
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @param  list<array{line: int|null, message: string, hint: string}>|null  $diagnosis
     * @param  array{title: string, source: string}|null  $project
     * @return array{role: string, text: string, sources: list<array<string, mixed>>, latex: string|null, mode: string, errors?: list<array<string, mixed>>}
     */
    private function extractive(string $question, ?array $project, array $sources, ?array $diagnosis): array
    {
        if ($diagnosis !== null) {
            $lines = array_map(
                fn ($e) => ($e['line'] ? 'Ligne '.$e['line'].' — ' : '').$e['hint'],
                $diagnosis,
            );

            return ['role' => 'assistant', 'mode' => 'extractive', 'sources' => [], 'latex' => null, 'errors' => $diagnosis,
                'text' => "J’ai lu le journal de compilation. Voici ce qui bloque :\n\n- ".implode("\n- ", $lines)];
        }

        if (! $sources) {
            return ['role' => 'assistant', 'mode' => 'extractive', 'sources' => [], 'latex' => null,
                'text' => 'Je n’ai trouvé aucun passage de votre bibliothèque qui corresponde à cette demande. Ajoutez le document concerné, ou reformulez avec les mots employés dans le cours.'];
        }

        $intro = $project
            ? 'Voici les passages disponibles pour travailler votre fiche. Le mode actuel restitue les sources. Pour rédiger de nouveaux exercices, activez un modèle de génération opérationnel dans la configuration de l’agent.'
            : 'Voici ce que disent vos documents. Les passages sont cités tels quels, du plus proche au plus éloigné de votre question.';
        $lines = array_map(
            fn ($s) => '['.$s['n'].'] '.$this->preview($s['excerpt']),
            array_slice($sources, 0, 3),
        );

        return [
            'role' => 'assistant',
            'mode' => 'extractive',
            'text' => $intro."\n\n".implode("\n\n", $lines),
            'sources' => $sources,
            'latex' => $project ? $this->latex->toLatex($sources[0]['excerpt']) : null,
        ];
    }

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @param  list<array<string, mixed>>  $sources
     * @param  list<array{line: int|null, message: string, hint: string}>|null  $diagnosis
     * @param  array{title: string, source: string}|null  $project
     * @return array{role: string, text: string, sources: list<array<string, mixed>>, latex: string|null, mode: string, errors?: list<array<string, mixed>>}
     */
    private function generated(string $question, array $history, ?array $project, array $sources, ?array $diagnosis): array
    {
        $response = $this->engine->request('rag', [
            'question' => $question,
            'mode' => $project ? 'latex' : 'library',
            'sources' => array_map(fn ($s) => [
                'n' => $s['n'],
                'title' => Str::limit($s['title'], 160, ''),
                'heading' => $s['heading'] ? Str::limit($s['heading'], 200, '') : null,
                'content' => Str::limit($s['excerpt'], 1800, ''),
            ], $sources),
            'history' => array_map(
                fn ($m) => ['role' => $m['role'], 'text' => Str::limit($m['text'], 900, '')],
                array_slice($history, -4),
            ),
            'project' => $project ? Str::limit($project['source'], 6000, '') : null,
            'errors' => $diagnosis ? array_map(fn ($e) => ($e['line'] ? 'l.'.$e['line'].' ' : '').$e['message'], $diagnosis) : [],
        ]);

        $payload = $response->json();
        abort_if(! is_array($payload) || Validator::make($payload, [
            'answer' => ['required', 'string', 'min:3', 'max:12000'],
            'citations' => ['required', 'array', 'max:20'],
            'citations.*' => ['integer'],
            'latex' => ['nullable', 'string', 'max:30000'],
        ])->fails(), 502);

        $answer = trim((string) $response->json('answer'));
        abort_if($answer === '', 502);
        $known = array_column($sources, 'n');
        // Une citation vers un passage non fourni est retirée, jamais conservée.
        $answer = (string) preg_replace_callback('/\[(\d{1,2})\]/', fn ($m) => in_array((int) $m[1], $known, true) ? $m[0] : '', $answer);
        $cited = array_values(array_intersect(array_map('intval', (array) $response->json('citations', [])), $known));
        preg_match_all('/\[(\d{1,2})\]/', $answer, $inline);
        // Une réponse documentaire rédigée sans citation visible n'est pas livrée.
        abort_if($sources && $diagnosis === null && count($inline[1]) === 0, 502);
        $cited = array_values(array_unique([...$cited, ...array_map('intval', $inline[1])]));

        $latex = $response->json('latex');
        $latex = is_string($latex) && trim($latex) !== '' && ! preg_match(self::FORBIDDEN, $latex) ? trim($latex) : null;

        return [
            'role' => 'assistant',
            'mode' => 'local',
            'text' => Str::limit($answer, 4000),
            'sources' => array_values(array_filter($sources, fn ($s) => in_array($s['n'], $cited, true))) ?: $sources,
            'latex' => $project ? $latex : null,
        ] + ($diagnosis ? ['errors' => $diagnosis] : []);
    }

    /** Début lisible d'un passage : sans tableau ni bloc de code, formules gardées entières. */
    private function preview(string $excerpt): string
    {
        $text = preg_replace(['/^\s*\|.*$/m', '/```.*?```/s', '/<table.*?<\/table>/s'], '', $excerpt) ?? $excerpt;
        $text = trim(preg_replace('/[ \t]+/', ' ', preg_replace("/\n{2,}/", "\n", $text) ?? $text) ?? $text);
        if (mb_strlen($text) <= 320) {
            return $text;
        }
        $cut = mb_substr($text, 0, 320);
        // Ne pas couper au milieu d'une formule $…$.
        if (substr_count($cut, '$') % 2 === 1) {
            $cut = mb_substr($cut, 0, (int) mb_strrpos($cut, '$'));
        }

        return rtrim($cut).'…';
    }
}
