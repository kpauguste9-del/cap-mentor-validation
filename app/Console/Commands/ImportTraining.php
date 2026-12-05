<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ImportTraining extends Command
{
    protected $signature = 'cap:import-training {manifest : Manifeste JSON local} {--publish : Publier les modules dans le catalogue privé}';

    protected $description = 'Importer les capsules, lectures et quiz sans réinitialiser les acquis des comptes';

    public function handle(): int
    {
        $manifest = $this->readJson($this->argument('manifest'));
        $content = $this->readJson(resource_path('training/quizzes-v1.json'));
        $this->info('Vérification et copie des médias sur le disque privé.');
        foreach ($manifest['lessons'] as &$lesson) {
            $lesson['stored_video'] = $this->asset($lesson['video'], 'mp4');
            foreach ($lesson['readings'] as &$reading) {
                $reading['stored'] = $this->asset($reading['path'], 'pdf');
            }
            unset($reading);
        }
        unset($lesson);
        foreach ($manifest['readings'] as &$reading) {
            $reading['stored'] = $this->asset($reading['path'], 'pdf');
        }
        unset($reading);
        DB::transaction(function () use ($manifest, $content) {
            $ids = [];
            foreach (array_unique(array_column($manifest['lessons'], 'module')) as $number) {
                $definition = $content[$number];
                $existing = DB::table('training_modules')->where('slug', 'capmentor-m'.$number)->first();
                $values = ['title' => $definition['title'], 'summary' => $definition['summary'], 'position' => $number, 'updated_at' => now()];
                if ($this->option('publish')) {
                    $values['published'] = true;
                }
                if ($existing) {
                    DB::table('training_modules')->where('id', $existing->id)->update($values);
                    $id = $existing->id;
                } else {
                    $id = DB::table('training_modules')->insertGetId($values + ['slug' => 'capmentor-m'.$number, 'created_at' => now()]);
                }
                $ids[$number] = $id;
                $quiz = DB::table('training_quizzes')->where(['module_id' => $id, 'version' => $definition['version']])->first();
                if ($quiz && (json_decode($quiz->questions, true) !== $definition['questions'] || $quiz->pass_score !== $definition['pass_score'])) {
                    throw new RuntimeException('Le quiz a changé : créer une nouvelle version avant réimport.');
                }
                if (! $quiz) {
                    DB::table('training_quizzes')->insert(['module_id' => $id, 'version' => $definition['version'],
                        'pass_score' => $definition['pass_score'], 'questions' => json_encode($definition['questions'], JSON_THROW_ON_ERROR),
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
            foreach ($manifest['lessons'] as $lesson) {
                $key = 'capmentor-capsule-'.$lesson['key'];
                $existing = DB::table('lessons')->where('import_key', $key)->first();
                $values = ['training_module_id' => $ids[$lesson['module']], 'module' => 'Module '.$lesson['module'].' — '.$content[$lesson['module']]['title'],
                    'title' => $lesson['title'], 'objective' => $lesson['objective'], 'transcript' => $lesson['transcript'],
                    'transcript_label' => count($lesson['readings']) ? 'Texte du PDF associé' : 'À propos de cette capsule',
                    'video' => $lesson['stored_video'], 'position' => $lesson['position'], 'updated_at' => now()];
                if ($this->option('publish')) {
                    $values['published'] = true;
                }
                if ($existing) {
                    DB::table('lessons')->where('id', $existing->id)->update($values);
                    $id = $existing->id;
                } else {
                    $id = DB::table('lessons')->insertGetId($values + ['import_key' => $key, 'created_at' => now()]);
                }
                foreach ($lesson['readings'] as $position => $reading) {
                    $this->reading($ids[$lesson['module']], $id, $reading, $lesson['key'].'-'.$position, $position);
                }
            }
            foreach ($manifest['readings'] as $reading) {
                $this->reading($ids[$reading['module']], null, $reading, 'module-'.$reading['module'].'-synthese', 1000);
            }
        });
        $this->info(count($manifest['lessons']).' capsules importées. Les acquis existants sont conservés.');

        return self::SUCCESS;
    }

    private function asset(string $source, string $extension): string
    {
        if (! is_file($source) || mime_content_type($source) !== ($extension === 'pdf' ? 'application/pdf' : 'video/mp4')) {
            throw new RuntimeException('Média absent ou format invalide : '.basename($source));
        }
        $name = hash_file('sha256', $source).'.'.$extension;
        $path = 'training/'.($extension === 'pdf' ? 'readings/' : 'capsules/').$name;
        if (! Storage::disk('local')->exists($path)) {
            $stored = Storage::disk('local')->putFileAs(dirname($path), new File($source), $name);
            if ($stored === false) {
                throw new RuntimeException('La copie privée du média a échoué.');
            }
        }

        return $path;
    }

    /** @return array<string|int, mixed> */
    private function readJson(string $path): array
    {
        $text = is_file($path) ? file_get_contents($path) : false;
        if ($text === false) {
            throw new RuntimeException('Fichier JSON absent ou illisible : '.basename($path));
        }
        $data = json_decode($text, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new RuntimeException('Le fichier doit contenir un objet ou une liste JSON.');
        }

        return $data;
    }

    /** @param array<string, mixed> $reading */
    private function reading(int $module, ?int $lesson, array $reading, string $key, int $position): void
    {
        $existing = DB::table('training_readings')->where('import_key', $key)->first();
        $values = ['module_id' => $module, 'lesson_id' => $lesson, 'title' => $reading['title'], 'path' => $reading['stored'],
            'position' => $position, 'updated_at' => now()];
        if ($existing) {
            DB::table('training_readings')->where('id', $existing->id)->update($values);
        } else {
            DB::table('training_readings')->insert($values + ['import_key' => $key, 'created_at' => now()]);
        }
    }
}
