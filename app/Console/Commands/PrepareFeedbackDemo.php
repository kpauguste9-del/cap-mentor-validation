<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Feedback\CsvReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class PrepareFeedbackDemo extends Command
{
    protected $signature = 'cap:prepare-feedback-demo {input? : Fichier ODS des feedbacks} {--output= : Dossier privé de destination}';

    protected $description = 'Prépare des identités fictives et des CSV privés pour la démonstration';

    public function handle(CsvReader $reader): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Commande réservée aux environnements local et testing.');

            return self::FAILURE;
        }
        try {
            $rows = $this->rows($this->argument('input') ?: base_path('cap-feedback.ods'));
            $rows = array_values(array_filter($rows, fn ($row) => $reader->clean($row['commentaire']) !== ''));
            if (! $rows) {
                throw new RuntimeException('Aucun commentaire renseigné.');
            }
            $output = $this->option('output') ?: storage_path('app/private/feedback-demo');
            if (! is_dir($output) && ! mkdir($output, 0700, true)) {
                throw new RuntimeException('Impossible de créer le dossier de destination.');
            }
            $teachers = DB::transaction(function () {
                $accounts = [];
                for ($i = 1; $i <= 3; $i++) {
                    $external = sprintf('DEMO_TEACHER_%03d', $i);
                    $account = User::where('feedback_external_id', $external)->first();
                    if ($account && (! $account->is_feedback_demo || $account->role !== 'enseignant')) {
                        throw new RuntimeException('Identité de démonstration déjà utilisée par un autre compte.');
                    }
                    if (! $account) {
                        $email = sprintf('enseignant-demo-%03d@cap-mentor.invalid', $i);
                        if (User::where('email', $email)->exists()) {
                            throw new RuntimeException('Adresse de démonstration déjà utilisée. Aucun compte modifié.');
                        }
                        $account = new User;
                        $account->forceFill(['name' => 'Enseignant démo '.$i, 'email' => $email, 'password' => Str::random(64), 'email_verified_at' => now(), 'role' => 'enseignant', 'feedback_external_id' => $external, 'is_feedback_demo' => true])->save();
                    }
                    $accounts[] = $account;
                }

                return $accounts;
            });
            $files = [];
            foreach (array_chunk($rows, 1000) as $batch => $chunk) {
                $path = $output.sprintf('/demo-feedbacks-%03d.csv', $batch + 1);
                $temporary = tempnam($output, '.feedback-');
                $handle = fopen($temporary, 'w');
                try {
                    fwrite($handle, "\xEF\xBB\xBF");
                    fputcsv($handle, ['Identifiant externe', 'Commentaire', 'Source', 'Groupe', 'Cycle'], ';', '"', '');
                    foreach ($chunk as $row) {
                        // Répartition illustrative stable, sans reconstituer une identité réelle.
                        $context = $row['niveau'].'|'.$row['matieres'];
                        $teacher = $teachers[hexdec(substr(hash('sha256', $context), 0, 6)) % 3];
                        fputcsv($handle, [$teacher->feedback_external_id, $reader->clean($row['commentaire']), 'parent', $reader->clean($context), 'DEMO'], ';', '"', '');
                    }
                } finally {
                    fclose($handle);
                }
                if (! rename($temporary, $path)) {
                    throw new RuntimeException('Impossible de finaliser le CSV.');
                }
                chmod($path, 0600);
                $files[] = basename($path);
            }
            file_put_contents($output.'/manifest.json', json_encode(['demo' => true, 'association' => 'fictive', 'source_sha256' => hash_file('sha256', $this->argument('input') ?: base_path('cap-feedback.ods')), 'comments' => count($rows), 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            chmod($output.'/manifest.json', 0600);
            $this->info(count($rows).' commentaires préparés en '.count($files).' lots : '.$output);
            $this->warn('Attributions fictives. Aucun feedback importé ou validé automatiquement. Comptes sans mot de passe partagé ; aucun administrateur créé.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function rows(string $path): array
    {
        if (! is_file($path) || filesize($path) > 20 * 1024 * 1024) {
            throw new RuntimeException('Fichier ODS introuvable ou supérieur à 20 Mo.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Archive ODS invalide.');
        }
        $size = $zip->statName('content.xml')['size'] ?? 0;
        $xml = $size > 0 && $size <= 20 * 1024 * 1024 ? $zip->getFromName('content.xml') : false;
        $zip->close();
        if ($xml === false || str_contains(strtoupper($xml), '<!DOCTYPE')) {
            throw new RuntimeException('Contenu ODS invalide.');
        }
        $document = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        if ($document === false) {
            throw new RuntimeException('XML ODS invalide.');
        }
        $tableNs = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
        $document->registerXPathNamespace('table', $tableNs);
        $rows = [];
        foreach ($document->xpath('(//table:table)[1]/table:table-row') ?: [] as $row) {
            $cells = [];
            foreach ($row->children($tableNs) as $cell) {
                $cell->registerXPathNamespace('text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0');
                $paragraphs = $cell->xpath('.//text:p') ?: [];
                $value = implode("\n", array_map(fn ($p) => html_entity_decode(strip_tags($p->asXML()), ENT_QUOTES | ENT_XML1, 'UTF-8'), $paragraphs));
                $repeat = min(100, (int) ($cell->attributes($tableNs)['number-columns-repeated'] ?? 1));
                array_push($cells, ...array_fill(0, max(1, $repeat), $value));
            }
            if (array_filter($cells, fn ($v) => trim($v) !== '')) {
                $repeat = (int) ($row->attributes($tableNs)['number-rows-repeated'] ?? 1);
                if ($repeat < 1 || count($rows) + $repeat > 50000) {
                    throw new RuntimeException('Trop de lignes dans le fichier ODS.');
                }
                array_push($rows, ...array_fill(0, $repeat, $cells));
            }
        }
        $headers = array_map('trim', array_shift($rows) ?? []);
        while ($headers && end($headers) === '') {
            array_pop($headers);
        }
        if (count(array_unique($headers)) !== count($headers)) {
            throw new RuntimeException('Colonnes ODS dupliquées.');
        }
        foreach (['niveau', 'matieres', 'commentaire'] as $required) {
            if (! in_array($required, $headers, true)) {
                throw new RuntimeException('Colonnes ODS requises : niveau, matieres, commentaire.');
            }
        }

        return array_map(fn ($row) => array_combine($headers, array_slice(array_pad($row, count($headers), ''), 0, count($headers))), $rows);
    }
}
