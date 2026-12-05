<?php

namespace App\Services\Knowledge;

use Illuminate\Http\UploadedFile;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Ramène un fichier déposé au Markdown commun de la bibliothèque.
 *
 * - .md, .txt : lus tels quels ;
 * - .tex : préambule retiré, sections converties en titres ;
 * - .zip : sortie MinerU déjà produite (le plus gros fichier .md est retenu) ;
 * - .pdf : MinerU si l'outil est configuré, sinon pdftotext (équations non garanties).
 */
class DocumentImporter
{
    public function __construct(private LatexConverter $latex) {}

    /** @return array{origin: string, markdown: string, notice: string|null, latex_source?: string} */
    public function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        if ($path === false) {
            throw new RuntimeException('Le fichier n’a pas pu être lu.');
        }

        return match ($extension) {
            'md', 'markdown' => ['origin' => 'markdown', 'markdown' => $this->text((string) file_get_contents($path)), 'notice' => null],
            'txt' => ['origin' => 'texte', 'markdown' => $this->text((string) file_get_contents($path)), 'notice' => null],
            'tex' => $this->fromLatex($path),
            'zip' => ['origin' => 'mineru', 'markdown' => $this->fromMineruArchive($path), 'notice' => null],
            'pdf' => $this->fromPdf($path),
            default => throw new RuntimeException('Format non pris en charge.'),
        };
    }

    public function mineruAvailable(): bool
    {
        $binary = config('knowledge.mineru_binary');

        return is_string($binary) && $binary !== '' && is_executable($binary);
    }

    /** @return array{origin: string, markdown: string, notice: null, latex_source: string} */
    private function fromLatex(string $path): array
    {
        $source = $this->text((string) file_get_contents($path));
        if (mb_strlen($source) > 200000) {
            throw new RuntimeException('La source LaTeX dépasse la limite de 200 000 caractères de l’atelier.');
        }

        return ['origin' => 'latex', 'markdown' => $this->latex->toMarkdown($source), 'notice' => null, 'latex_source' => $source];
    }

    /** @return array{origin: string, markdown: string, notice: string|null} */
    private function fromPdf(string $path): array
    {
        $work = storage_path('app/private/imports/'.Str::uuid());
        File::ensureDirectoryExists($work, 0700);
        try {
            File::copy($path, $work.'/document.pdf');
            if ($this->mineruAvailable()) {
                File::ensureDirectoryExists($work.'/out', 0700);
                $command = config('knowledge.mineru_cli') === 'legacy' ? [
                    (string) config('knowledge.mineru_binary'),
                    '-p', $work.'/document.pdf',
                    '-o', $work.'/out',
                    '-b', (string) config('knowledge.mineru_backend'),
                    '-l', 'latin',
                ] : [
                    (string) config('knowledge.mineru_binary'), 'parse', $work.'/document.pdf',
                    '-o', $work.'/out/document.md', '--tier', (string) config('knowledge.mineru_tier'),
                ];
                try {
                    $result = Process::path($work)
                        ->env([
                            'MINERU_HOME' => (string) config('knowledge.mineru_home'),
                            'MINERU_MODEL_SOURCE' => 'local',
                            'MINERU_MODEL_SMALL_BACKEND' => 'onnx',
                            'MINERU_MODEL_ONNX_DEVICE' => 'cpu',
                            'MINERU_TELEMETRY_DISABLED' => '1',
                            'HF_HUB_OFFLINE' => '1',
                            'HF_HUB_DISABLE_TELEMETRY' => '1',
                            'GRADIO_ANALYTICS_ENABLED' => 'false',
                            'MINERU_PROCESSING_WINDOW_SIZE' => '1',
                            'MINERU_INTRA_OP_NUM_THREADS' => '2',
                            'MINERU_INTER_OP_NUM_THREADS' => '1',
                        ])
                        ->timeout((int) config('knowledge.mineru_timeout'))->run($command);
                    if ($result->successful() && ($markdown = $this->largestMarkdown($work.'/out')) !== null) {
                        return ['origin' => 'mineru', 'markdown' => $markdown, 'notice' => null];
                    }
                } catch (ProcessTimedOutException) {
                    // Le repli est signalé ci-dessous, jamais présenté comme une extraction MinerU.
                }
                // MinerU a échoué : on garde au moins le texte brut.
            }

            $binary = (string) config('knowledge.pdftotext_binary');
            if (! is_executable($binary)) {
                throw new RuntimeException('Aucun extracteur PDF n’est installé sur le serveur.');
            }
            $result = Process::path($work)->timeout(120)->run([$binary, '-enc', 'UTF-8', '-nopgbrk', $work.'/document.pdf', '-']);
            if (! $result->successful() || trim($result->output()) === '') {
                throw new RuntimeException($this->mineruAvailable()
                    ? 'MinerU n’a pas pu extraire ce PDF et aucune couche texte n’est lisible. Essayez un extrait plus court ou une numérisation plus nette.'
                    : 'Ce PDF ne contient pas de texte lisible. Un PDF scanné nécessite MinerU.');
            }

            return [
                'origin' => 'pdf',
                'markdown' => $this->paragraphs($result->output()),
                'notice' => 'Texte extrait sans MinerU : les formules et tableaux peuvent être incomplets.',
            ];
        } finally {
            File::deleteDirectory($work);
        }
    }

    private function fromMineruArchive(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('L’archive est illisible.');
        }
        $best = null;
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat && str_ends_with(strtolower($stat['name']), '.md') && $stat['size'] > $size && $stat['size'] < 8_000_000) {
                $best = $stat['name'];
                $size = $stat['size'];
            }
        }
        $markdown = $best !== null ? $zip->getFromName($best) : false;
        $zip->close();
        if ($markdown === false) {
            throw new RuntimeException('L’archive ne contient pas de fichier Markdown produit par MinerU.');
        }

        return $this->text($markdown);
    }

    private function largestMarkdown(string $directory): ?string
    {
        if (! File::isDirectory($directory)) {
            return null;
        }
        $files = collect(File::allFiles($directory))
            ->filter(fn ($f) => strtolower($f->getExtension()) === 'md')
            ->sortByDesc(fn ($f) => $f->getSize());
        $file = $files->first();

        if ($file === null) {
            return null;
        }
        $text = $this->text((string) File::get($file->getPathname()));

        return $text !== '' ? $text : null;
    }

    private function paragraphs(string $text): string
    {
        // pdftotext coupe les lignes : on recolle les phrases d'un même paragraphe.
        $text = preg_replace("/(?<![.!?:;\n])\n(?!\n)/", ' ', $this->text($text)) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    private function text(string $raw): string
    {
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $raw = str_replace(["\r\n", "\r", "\u{FEFF}"], ["\n", "\n", ''], $raw);

        return mb_substr(trim($raw), 0, (int) config('knowledge.max_markdown_chars'));
    }
}
