<?php

namespace App\Services\Eef;

use App\Services\Knowledge\Chunker;
use App\Services\Knowledge\DocumentImporter;
use App\Services\Knowledge\Terms;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class Corpus
{
    public function __construct(private Chunker $chunker, private DocumentImporter $importer) {}

    public function index(string $file): array
    {
        $filename = basename($file);
        $hash = hash_file('sha256', $file);
        $previous = DB::table('eef_documents')->where('filename', $filename)->first();
        if ($previous && $previous->sha256 === $hash) {
            return ['filename' => $filename, 'chunks' => $previous->chunk_count, 'unchanged' => true, 'ocr' => (bool) $previous->ocr];
        }
        $extraction = Process::timeout(60)->run(['/usr/bin/pdftotext', '-enc', 'UTF-8', '-layout', $file, '-']);
        if (! $extraction->successful()) {
            throw new RuntimeException('Extraction impossible : '.$filename);
        }
        $pages = explode("\f", $extraction->output());
        if (trim(end($pages)) === '') {
            array_pop($pages);
        }
        $ocr = mb_strlen(trim($extraction->output())) < 200;
        $work = storage_path('app/private/eef-work/'.Str::uuid());
        File::ensureDirectoryExists($work, 0700);
        $chunks = [];
        try {
            foreach ($pages as $index => $text) {
                if ($ocr) {
                    $split = Process::timeout(30)->run(['/usr/bin/pdfseparate', '-f', (string) ($index + 1), '-l', (string) ($index + 1), $file, $work.'/page-%d.pdf']);
                    if (! $split->successful()) {
                        throw new RuntimeException('Préparation OCR impossible : '.$filename);
                    }
                    $result = $this->importer->read(new UploadedFile($work.'/page-'.($index + 1).'.pdf', 'page.pdf', 'application/pdf', null, true));
                    if ($result['origin'] !== 'mineru') {
                        throw new RuntimeException('OCR incomplet : '.$filename);
                    }
                    $text = $result['markdown'];
                }
                $text = preg_replace('/(\pL)-\R(\pL)/u', '$1$2', $text);
                foreach ($this->chunker->split($text, 1600) as $position => $chunk) {
                    if (mb_strlen(trim($chunk['content'])) < 60) {
                        continue;
                    }
                    $chunks[] = ['page' => $index + 1, 'position' => $position, 'content' => $chunk['content'], 'terms' => json_encode(Terms::of($chunk['content']))];
                }
            }
            if (! $chunks) {
                throw new RuntimeException('Aucun passage exploitable : '.$filename);
            }
            $path = 'eef-originals/'.$hash.'.pdf';
            Storage::disk('local')->put($path, file_get_contents($file));
            $title = Str::headline(preg_replace('/(?:_guidance-report|_practitioner-tool|_v\.|\.v\.).*$/', '', pathinfo($filename, PATHINFO_FILENAME)));
            DB::transaction(function () use ($filename, $hash, $path, $title, $pages, $chunks, $ocr) {
                DB::table('eef_documents')->updateOrInsert(['filename' => $filename], ['sha256' => $hash, 'title' => 'EEF — '.$title, 'pdf_path' => $path, 'pages' => count($pages), 'chunk_count' => count($chunks), 'ocr' => $ocr, 'indexed_at' => now()]);
                $id = DB::table('eef_documents')->where('filename', $filename)->value('id');
                DB::table('eef_chunks')->where('document_id', $id)->delete();
                foreach (array_chunk($chunks, 100) as $batch) {
                    DB::table('eef_chunks')->insert(array_map(fn ($chunk) => ['document_id' => $id] + $chunk, $batch));
                }
            });
        } finally {
            File::deleteDirectory($work);
        }

        return ['filename' => $filename, 'chunks' => count($chunks), 'unchanged' => false, 'ocr' => $ocr];
    }

    public function search(string $question): array
    {
        // Expansion bilingue locale : aucune traduction ou embedding à distance.
        $normalized = strtolower(Str::ascii($question));
        if (preg_match('/\b(president|election|bitcoin|crypto|marketing|bourse|recette|gateau|contrat commercial|vacances)\b/', $normalized) && ! preg_match('/eleve|enseign|pedagog|apprent|metacogn|etay/', $normalized)) {
            return [];
        }
        $expansions = [
            'metacogn' => 'metacognition metacognitive', 'autoreg' => 'self regulation selfregulated',
            'planifi' => 'planning plan', 'prepar' => 'planning plan', 'verifi' => 'monitoring check understanding',
            'compren' => 'understanding monitoring', 'compris' => 'understanding monitoring',
            'evalu' => 'evaluation evaluate reflection', 'bilan' => 'evaluation reflect',
            'etay' => 'scaffolding scaffold', 'aide' => 'support scaffolding', 'accompagn' => 'support scaffold',
            'indice' => 'prompt scaffold', 'guide' => 'guided scaffolding', 'autonom' => 'independent independence',
            'model' => 'modelling model', 'exemple' => 'worked example modelling', 'haute voix' => 'think aloud modelling',
            'dialog' => 'talk discussion questioning', 'discu' => 'talk discussion', 'questionner' => 'questioning questions', 'poser des questions' => 'questioning questions',
            'motiva' => 'motivation', 'confiance' => 'motivation', 'memoir' => 'memory retrieval', 'oubli' => 'memory recall retrieval',
            'rappel' => 'recall retrieval', 'strateg' => 'strategy strategies', 'resolu' => 'problem solving', 'reflex' => 'reflection reflect',
        ];
        $expanded = $normalized;
        foreach ($expansions as $key => $english) {
            if (preg_match('/eleve|enfant|prof|cours|seance|appren|metacog|etay|memoir|class|enseign|tache|strateg|teacher|pupil|student|learn|scaffold|cognit/', $normalized) && str_contains($normalized, $key)) {
                $expanded .= ' '.$english;
            }
        }
        $query = Terms::of($expanded);
        foreach (Terms::of('how what why can do does did help give please about this that with from for are was were being have has had will would could should their them they your our an as at be it its by if than not no only also which when where teacher teachers teaching pupil pupils student students school schools apprendre apprentissage eleve enseignant professeur besoin souhaite veux voudrais savoir apprendre document fiche EEF repondre reponse') as $term => $count) {
            unset($query[$term]);
        }
        if (! $query) {
            return [];
        }
        $rows = DB::table('eef_chunks as c')->join('eef_documents as d', 'd.id', '=', 'c.document_id')->get(['c.*', 'd.title', 'd.pages', 'd.sha256']);
        if ($rows->isEmpty()) {
            return [];
        }
        $df = [];
        $lengths = [];
        $all = [];
        foreach ($rows as $row) {
            $terms = json_decode($row->terms, true) ?: [];
            $all[$row->id] = $terms;
            $lengths[$row->id] = array_sum($terms);
            foreach ($query as $term => $count) {
                if (isset($terms[$term])) {
                    $df[$term] = ($df[$term] ?? 0) + 1;
                }
            }
        }
        $average = max(1, array_sum($lengths) / count($lengths));
        $ranked = [];
        foreach ($rows as $row) {
            $score = 0;
            $matches = 0;
            $terms = $all[$row->id];
            foreach ($query as $term => $count) {
                if (! isset($terms[$term])) {
                    continue;
                } $matches++;
                $tf = $terms[$term];
                $idf = log(1 + (count($rows) - $df[$term] + 0.5) / ($df[$term] + 0.5));
                $score += $idf * ($tf * 2.2) / ($tf + 1.2 * (0.25 + 0.75 * $lengths[$row->id] / $average));
            }
            if ($score < config('eef.min_score') || $matches < min(2, count($query))) {
                continue;
            }
            $ranked[] = ['chunk_id' => (int) $row->id, 'document_id' => (int) $row->document_id, 'title' => $row->title, 'heading' => 'Page '.$row->page, 'page' => (int) $row->page, 'excerpt' => $row->content, 'score' => round($score, 3), 'score_method' => 'BM25', 'corpus' => 'eef', 'url' => '/referentiel/eef/'.$row->document_id.'/pdf?v='.$row->sha256.'#page='.$row->page];
        }
        usort($ranked, fn ($a, $b) => $b['score'] <=> $a['score']);
        $selected = [];
        $counts = [];
        foreach ($ranked as $source) {
            $id = $source['document_id'];
            if (($counts[$id] ?? 0) >= 2) {
                continue;
            }
            $counts[$id] = ($counts[$id] ?? 0) + 1;
            $source['n'] = count($selected) + 1;
            $selected[] = $source;
            if (count($selected) >= config('eef.top_k')) {
                break;
            }
        }

        return $selected;
    }
}
