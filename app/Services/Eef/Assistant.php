<?php

namespace App\Services\Eef;

use App\Services\MentorEngine;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class Assistant
{
    public function __construct(private Corpus $corpus, private MentorEngine $engine) {}

    public function reply(string $question, array $history = []): array
    {
        $sources = $this->corpus->search($question);
        $base = ['role' => 'assistant', 'agent' => 'mentor', 'sources' => $sources, 'latex' => null, 'corpus' => 'eef'];
        if (! $sources) {
            return $base + ['text' => 'Je ne trouve pas de passage suffisamment pertinent dans le référentiel EEF disponible, principalement consacré à la métacognition et à l’étayage. Je préfère ne pas inventer de réponse. Précisez votre question ou ajoutez un document adapté.', 'mode' => 'extractive', 'fallback' => false, 'abstained' => true];
        }
        $fallback = false;
        if (config('agents.mentor_driver') === 'local') {
            try {
                $result = $this->engine->request('rag', ['question' => $question, 'mode' => 'library', 'sources' => array_map(fn ($s) => ['n' => $s['n'], 'title' => $s['title'], 'heading' => $s['heading'], 'content' => Str::limit($s['excerpt'], 1800, '')], $sources), 'history' => array_map(fn ($m) => ['role' => $m['role'], 'text' => Str::limit($m['text'], 900, '')], array_slice($history, -4)), 'project' => null, 'errors' => []])->json();
                abort_if(! is_array($result) || Validator::make($result, ['answer' => 'required|string|min:3|max:12000', 'citations' => 'required|array', 'citations.*' => 'integer'])->fails(), 502);
                preg_match_all('/\[(\d{1,2})\]/', $result['answer'], $inline);
                $known = array_column($sources, 'n');
                $cited = array_map('intval', $inline[1]);
                abort_if(! $cited || array_diff($cited, $known) || array_diff($result['citations'], $known), 502);

                return array_replace($base, ['text' => $result['answer'], 'mode' => 'local', 'fallback' => false, 'sources' => array_values(array_filter($sources, fn ($s) => in_array($s['n'], $cited, true)))]);
            } catch (HttpExceptionInterface) {
                $fallback = true;
            }
        }
        $extracts = array_map(fn ($s) => '['.$s['n'].'] '.$s['excerpt'], array_slice($sources, 0, 3));

        return $base + ['text' => "Voici les passages EEF retrouvés, reproduits dans leur langue originale. Cette réponse est une restitution documentaire, sans génération d’IA.\n\n".implode("\n\n", $extracts), 'mode' => 'extractive', 'fallback' => $fallback];
    }
}
