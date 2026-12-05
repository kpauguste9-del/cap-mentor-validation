<?php

namespace App\Services\Feedback;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CsvReader
{
    private const ALIASES = [
        'external_id' => ['external_id', 'identifiant_externe', 'id_externe', 'sabi_enseignant_id'],
        'teacher_id' => ['teacher_id', 'id_professeur', 'id_enseignant', 'identifiant_professeur', 'identifiant_enseignant', 'professeur_id', 'enseignant_id'],
        'email' => ['email', 'e_mail', 'courriel', 'email_professeur', 'email_enseignant', 'adresse_email', 'teacher_email'],
        'name' => ['professeur', 'enseignant', 'nom_professeur', 'nom_enseignant', 'nom_du_professeur', 'nom_de_l_enseignant', 'teacher', 'teacher_name'],
        'content' => ['feedback', 'feedback_text', 'commentaire', 'commentaires', 'observation', 'observations', 'avis', 'retour', 'texte', 'contenu', 'commentaire_eleve', 'commentaire_parent', 'retour_pedagogique'],
        'source' => ['source', 'source_type', 'origine', 'auteur_du_retour', 'type_de_retour'],
        'date' => ['date', 'date_du_retour', 'date_feedback', 'date_observation', 'timestamp', 'observed_on'],
        'rating' => ['note', 'rating', 'score', 'evaluation', 'satisfaction'],
        'section' => ['section', 'section_id', 'groupe', 'classe', 'centre'],
        'cycle' => ['cycle', 'cycle_id', 'periode'],
    ];

    public function key(string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::ascii($value))), '_');
    }

    public function clean(string $value): string
    {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);

        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    public function read(string $bytes): array
    {
        if (str_starts_with($bytes, "\xFF\xFE") || str_starts_with($bytes, "\xFE\xFF")) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', str_starts_with($bytes, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
        } elseif (! mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }
        $bytes = ltrim($bytes, "\xEF\xBB\xBF");
        $best = [];
        $delimiter = ';';
        $rank = -1;
        foreach ([';', ',', "\t", '|'] as $candidate) {
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, $bytes);
            rewind($stream);
            $headers = fgetcsv($stream, null, $candidate, '"', '');
            fclose($stream);
            if (! is_array($headers)) {
                continue;
            }
            $map = $this->map($headers);
            $score = count($map) * 100 + count($headers);
            if ($score > $rank) {
                $rank = $score;
                $best = $headers;
                $delimiter = $candidate;
            }
        }
        $map = $this->map($best);
        if (! isset($map['content']) || ! array_intersect(['teacher_id', 'external_id', 'email', 'name'], array_keys($map))) {
            throw ValidationException::withMessages(['file' => 'Colonnes requises : Commentaire (ou Feedback) et Identifiant externe, Email, Professeur ou ID enseignant.']);
        }
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);
        fgetcsv($stream, null, $delimiter, '"', '');
        $teachers = User::where('role', 'enseignant')->whereNotNull('email_verified_at')->get(['id', 'name', 'email', 'feedback_external_id', 'is_feedback_demo']);
        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            if (count(array_filter($cells, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= 1000) {
                fclose($stream);
                throw ValidationException::withMessages(['file' => 'Maximum 1 000 lignes par import.']);
            }
            $values = [];
            foreach ($map as $field => $index) {
                $values[$field] = $this->clean((string) ($cells[$index] ?? ''));
            }
            $issues = [];
            if (mb_strlen($values['external_id'] ?? '') > 128) {
                $issues[] = 'Identifiant externe trop long (128 caractères maximum).';
            }
            if (count($cells) !== count($best)) {
                $issues[] = 'Nombre de colonnes incohérent.';
            }
            $content = $values['content'] ?? '';
            if ($content === '' || mb_strlen($content) > 10000) {
                $issues[] = 'Le commentaire doit contenir entre 1 et 10 000 caractères.';
            }
            $matches = $teachers;
            $identified = false;
            foreach (['teacher_id', 'external_id', 'email', 'name'] as $field) {
                if (($values[$field] ?? '') === '') {
                    continue;
                }
                $identified = true;
                $matches = $matches->filter(fn ($teacher) => match ($field) {
                    'teacher_id' => (string) $teacher->id === $values[$field],
                    'external_id' => $teacher->feedback_external_id === $values[$field],
                    'email' => mb_strtolower($teacher->email) === mb_strtolower($values[$field]),
                    default => $this->key($teacher->name) === $this->key($values[$field]),
                });
            }
            $teacherId = $identified && $matches->count() === 1 ? $matches->first()->id : null;
            $source = $this->source($values['source'] ?? '');
            if ($source === null) {
                $issues[] = 'Source inconnue : utilisez élève, parent ou équipe pédagogique.';
            }
            $date = null;
            if (($values['date'] ?? '') !== '') {
                foreach (['!d/m/Y', '!Y-m-d', '!d-m-Y', '!Y-m-d H:i:s', '!Y-m-d\TH:i:sP'] as $format) {
                    $parsed = \DateTimeImmutable::createFromFormat($format, $values['date']);
                    $errors = \DateTimeImmutable::getLastErrors();
                    if ($parsed && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                        $date = $parsed->format('Y-m-d');
                        break;
                    }
                }
                if ($date === null) {
                    $issues[] = 'Date invalide : utilisez JJ/MM/AAAA ou AAAA-MM-JJ.';
                }
            }
            $rating = null;
            if (($values['rating'] ?? '') !== '') {
                $number = str_replace(',', '.', $values['rating']);
                if (! is_numeric($number) || (float) $number < 0 || (float) $number > 100) {
                    $issues[] = 'Note invalide (nombre entre 0 et 100).';
                } else {
                    $rating = round((float) $number, 2);
                }
            }
            $gesture = null;
            $max = 0;
            foreach (config('coach.gestures') as $key => $definition) {
                $score = count(array_filter($definition['cues'], fn ($cue) => str_contains(Str::lower(Str::ascii($content)), Str::lower(Str::ascii($cue)))));
                if ($score > $max) {
                    $max = $score;
                    $gesture = $key;
                }
            }
            foreach (['section', 'cycle'] as $field) {
                if (mb_strlen($values[$field] ?? '') > 180) {
                    $issues[] = 'Section ou cycle trop long (180 caractères maximum).';
                }
            }
            $rows[] = ['line' => $line, 'teacher_id' => $teacherId, 'external_id' => ($values['external_id'] ?? '') ?: null, 'is_demo' => $teacherId !== null && (bool) $matches->first()->is_feedback_demo, 'identity' => implode(' · ', array_filter([$values['teacher_id'] ?? '', $values['external_id'] ?? '', $values['email'] ?? '', $values['name'] ?? ''])), 'content' => $content, 'source' => $source, 'observed_on' => $date, 'rating' => $rating, 'section' => ($values['section'] ?? '') ?: null, 'cycle' => ($values['cycle'] ?? '') ?: null, 'suggested_gesture' => $gesture, 'issues' => $issues];
        }
        fclose($stream);
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'Le CSV ne contient aucun retour.']);
        }

        return ['columns' => $map, 'rows' => $rows];
    }

    private function map(array $headers): array
    {
        $map = [];
        foreach ($headers as $index => $header) {
            foreach (self::ALIASES as $field => $aliases) {
                if (in_array($this->key((string) $header), $aliases, true)) {
                    if (isset($map[$field])) {
                        throw ValidationException::withMessages(['file' => 'Deux colonnes correspondent au même champ : '.$field.'.']);
                    }
                    $map[$field] = $index;
                }
            }
        }

        return $map;
    }

    private function source(string $value): ?string
    {
        return match ($this->key($value)) {
            '', 'eleve', 'eleves', 'apprenant', 'apprenants', 'student' => 'eleve',
            'parent', 'parents', 'famille', 'familles' => 'parent',
            'pedagogique', 'pedagogical_team', 'equipe_pedagogique', 'pole_pedagogique', 'observation_pedagogique' => 'pedagogique',
            default => null,
        };
    }
}
