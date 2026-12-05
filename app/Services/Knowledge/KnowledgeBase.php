<?php

namespace App\Services\Knowledge;

use App\Services\MentorEngine;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Indexation et recherche hybride dans la bibliothèque privée d'un professeur.
 *
 * La recherche combine BM25 (toujours disponible) et la similarité cosinus des
 * vecteurs quand un modèle d'embeddings local est autorisé. Les deux
 * classements sont fusionnés par rang réciproque (RRF), puis un seuil écarte
 * les passages trop éloignés de la question.
 */
class KnowledgeBase
{
    public function __construct(private Chunker $chunker, private MentorEngine $engine) {}

    /** Remplace les passages d'un document et retourne leur nombre. */
    public function index(int $documentId, int $userId, string $markdown): int
    {
        $chunks = $this->chunker->split($markdown);
        $vectors = $this->embed(array_map(
            fn ($c) => trim(($c['heading'] ? $c['heading']."\n" : '').$c['content']),
            $chunks,
        ));

        DB::transaction(function () use ($documentId, $userId, $chunks, $vectors) {
            DB::table('knowledge_chunks')->where('document_id', $documentId)->delete();
            foreach (array_chunk($chunks, 100, true) as $batch) {
                $rows = [];
                foreach ($batch as $position => $chunk) {
                    $rows[] = [
                        'document_id' => $documentId,
                        'user_id' => $userId,
                        'position' => $position,
                        'heading' => $chunk['heading'],
                        'content' => $chunk['content'],
                        // Le titre de section compte double : il résume souvent le passage.
                        'terms' => json_encode(Terms::of(str_repeat(($chunk['heading'] ?? '').' ', 2).$chunk['content'])),
                        'embedding' => isset($vectors[$position]) ? json_encode($vectors[$position]) : null,
                    ];
                }
                DB::table('knowledge_chunks')->insert($rows);
            }
            DB::table('knowledge_documents')->where('id', $documentId)->update([
                'chunk_count' => count($chunks),
                'embedding_model' => $vectors ? config('knowledge.embedding_model') : null,
                'status' => 'indexe',
                'updated_at' => now(),
            ]);
        });

        return count($chunks);
    }

    /**
     * @param  list<int>|null  $documentIds  restreint la recherche à ces documents
     * @return list<array{id: int, document_id: int, title: string, heading: string|null, content: string, score: float}>
     */
    public function search(int $userId, string $question, ?array $documentIds = null, ?int $limit = null): array
    {
        $limit ??= (int) config('knowledge.top_k');
        $query = DB::table('knowledge_chunks as c')
            ->join('knowledge_documents as d', 'd.id', '=', 'c.document_id')
            ->where('c.user_id', $userId)
            ->where('d.user_id', $userId);
        if ($documentIds) {
            $query->whereIn('c.document_id', $documentIds);
        }
        $rows = $query->get(['c.id', 'c.document_id', 'd.title', 'c.heading', 'c.content', 'c.terms', 'c.embedding']);
        if ($rows->isEmpty()) {
            return [];
        }

        $lexical = $this->bm25($rows->all(), Terms::of($question));
        $semantic = [];
        $queryVector = $rows->contains(fn ($r) => $r->embedding !== null) ? ($this->embed([$question])[0] ?? null) : null;
        if ($queryVector) {
            foreach ($rows as $row) {
                if ($row->embedding !== null) {
                    $semantic[$row->id] = $this->cosine($queryVector, json_decode($row->embedding, true));
                }
            }
            arsort($semantic);
            // Une similarité trop faible n'apporte aucun rang.
            $semantic = array_filter($semantic, fn ($s) => $s >= 0.35);
        }

        // Fusion par rang réciproque, normalisée : 1 = premier dans chaque liste active.
        $k = 10;
        $lists = array_values(array_filter([$lexical, $semantic]));
        if (! $lists) {
            return [];
        }
        $best = count($lists) / ($k + 1);
        $fused = [];
        foreach ($lists as $list) {
            $rank = 0;
            foreach (array_keys($list) as $id) {
                $fused[$id] = ($fused[$id] ?? 0) + 1 / ($k + 1 + $rank++);
            }
        }
        arsort($fused);

        $byId = $rows->keyBy('id');
        $results = [];
        foreach ($fused as $id => $score) {
            $score = round($score / $best, 3);
            // Le seuil garde au moins le meilleur passage lexical s'il en existe un.
            if ($score < config('knowledge.threshold') && $results) {
                break;
            }
            $row = $byId[$id];
            $results[] = [
                'id' => (int) $row->id,
                'document_id' => (int) $row->document_id,
                'title' => $row->title,
                'heading' => $row->heading,
                'content' => $row->content,
                'score' => $score,
            ];
            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }

    /**
     * @param  array<int, \stdClass>  $rows
     * @param  array<string, int>  $query
     * @return array<int, float>
     */
    private function bm25(array $rows, array $query): array
    {
        if (! $query) {
            return [];
        }
        $docs = [];
        $df = [];
        $total = 0;
        foreach ($rows as $row) {
            $terms = json_decode($row->terms, true) ?: [];
            $docs[$row->id] = $terms;
            $total += array_sum($terms);
            foreach (array_keys($query) as $term) {
                if (isset($terms[$term])) {
                    $df[$term] = ($df[$term] ?? 0) + 1;
                }
            }
        }
        $n = count($docs);
        $avg = max(1, $total / max(1, $n));
        $scores = [];
        foreach ($docs as $id => $terms) {
            $length = array_sum($terms);
            $score = 0.0;
            foreach (array_keys($query) as $term) {
                if (! isset($terms[$term])) {
                    continue;
                }
                $idf = log(1 + ($n - $df[$term] + 0.5) / ($df[$term] + 0.5));
                $tf = $terms[$term];
                $score += $idf * ($tf * 2.2) / ($tf + 1.2 * (0.25 + 0.75 * $length / $avg));
            }
            if ($score > 0) {
                $scores[$id] = $score;
            }
        }
        arsort($scores);

        return $scores;
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    private function cosine(array $a, array $b): float
    {
        $dot = $na = $nb = 0.0;
        $count = min(count($a), count($b));
        for ($i = 0; $i < $count; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] ** 2;
            $nb += $b[$i] ** 2;
        }

        return $na && $nb ? $dot / sqrt($na * $nb) : 0.0;
    }

    /**
     * Vecteurs calculés par le moteur local, ou aucun si le driver est « none »
     * ou si le moteur est indisponible (la recherche lexicale prend le relais).
     *
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    private function embed(array $texts): array
    {
        if (config('knowledge.embedding_driver') !== 'local' || ! $texts) {
            return [];
        }
        $vectors = [];
        try {
            foreach (array_chunk($texts, 32) as $batch) {
                $response = $this->engine->request('embed', [
                    'model' => config('knowledge.embedding_model'),
                    'texts' => array_map(fn ($t) => mb_substr($t, 0, 4000), $batch),
                ]);
                $batchVectors = $response->json('vectors');
                if (! is_array($batchVectors) || count($batchVectors) !== count($batch)) {
                    return [];
                }
                array_push($vectors, ...$batchVectors);
            }
        } catch (HttpExceptionInterface) {
            return [];
        }

        return $vectors;
    }
}
