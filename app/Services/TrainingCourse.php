<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use stdClass;

/** Parcours privé : le serveur garde les prérequis et les acquis du compte. */
class TrainingCourse
{
    public function module(int $id): stdClass
    {
        return DB::table('training_modules')->where('published', true)->where('id', $id)->firstOrFail();
    }

    public function accessible(int $moduleId, int $userId): bool
    {
        $module = $this->module($moduleId);
        if (Gate::allows('publish-training') || DB::table('training_unlocks')->where(['user_id' => $userId, 'module_id' => $moduleId])->exists()) {
            return true;
        }
        $previous = DB::table('training_modules')->where('published', true)->where('position', '<', $module->position)->orderByDesc('position')->first();

        return $previous === null || $this->passed($previous->id, $userId);
    }

    public function guard(int $moduleId, int $userId): void
    {
        abort_unless($this->accessible($moduleId, $userId), 403, 'Validez le quiz du module précédent pour débloquer ce niveau.');
    }

    public function passed(int $moduleId, int $userId): bool
    {
        return DB::table('training_attempts as a')->join('training_quizzes as q', 'q.id', '=', 'a.quiz_id')
            ->where('q.module_id', $moduleId)->where('a.user_id', $userId)->where('a.passed', true)->exists();
    }

    public function quiz(int $moduleId): stdClass
    {
        return DB::table('training_quizzes')->where('module_id', $moduleId)->orderByDesc('version')->firstOrFail();
    }

    /** @return list<array<string, mixed>> */
    public function questions(stdClass $quiz): array
    {
        return json_decode($quiz->questions, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, mixed>> */
    public function catalog(int $userId): array
    {
        return array_values(DB::table('training_modules')->where('published', true)->orderBy('position')->get()->map(function ($module) use ($userId) {
            $locked = ! $this->accessible($module->id, $userId);
            $lessons = DB::table('lessons')->where('published', true)->where('training_module_id', $module->id)
                ->leftJoin('lesson_progress as p', function ($join) use ($userId) {
                    $join->on('p.lesson_id', '=', 'lessons.id')->where('p.user_id', $userId);
                })->orderBy('lessons.position')->get(['lessons.id', 'title', 'lessons.position', 'p.seconds', 'p.completed_at']);
            $readings = DB::table('training_readings')->where('module_id', $module->id)
                ->where(fn ($query) => $query->whereNull('lesson_id')->orWhereIn('lesson_id', DB::table('lessons')->where('published', true)->select('id')))
                ->leftJoin('training_reading_progress as p', function ($join) use ($userId) {
                    $join->on('p.reading_id', '=', 'training_readings.id')->where('p.user_id', $userId);
                })->orderBy('training_readings.position')->get(['training_readings.id', 'lesson_id', 'title', 'p.completed_at']);
            $items = [];
            foreach ($lessons as $lesson) {
                $items[] = ['id' => 'video-'.$lesson->id, 'type' => 'video', 'title' => $lesson->title,
                    'href' => '/formation/'.$lesson->id, 'completed' => $lesson->completed_at !== null];
                foreach ($readings->where('lesson_id', $lesson->id) as $reading) {
                    $items[] = $this->readingItem($reading);
                }
            }
            foreach ($readings->whereNull('lesson_id') as $reading) {
                $items[] = $this->readingItem($reading);
            }
            $quiz = DB::table('training_quizzes')->where('module_id', $module->id)->orderByDesc('version')->first();
            $passed = $this->passed($module->id, $userId);
            if ($quiz) {
                $items[] = ['id' => 'quiz-'.$module->id, 'type' => 'quiz', 'title' => 'Quiz de validation',
                    'href' => '/formation/modules/'.$module->id.'/quiz', 'completed' => $passed];
            }

            return ['id' => $module->id, 'title' => $module->title, 'summary' => $module->summary,
                'position' => $module->position, 'locked' => $locked, 'passed' => $passed, 'items' => $items,
                'videoCount' => $lessons->count(), 'readingCount' => $readings->count(),
                'href' => $items[0]['href'] ?? '/formation',
                'completedCount' => count(array_filter($items, fn ($item) => $item['completed'])),
                'passScore' => $quiz ? $quiz->pass_score : 80];
        })->all());
    }

    /** @return array<string, mixed> */
    private function readingItem(stdClass $reading): array
    {
        return ['id' => 'reading-'.$reading->id, 'type' => 'reading', 'title' => $reading->title,
            'href' => '/formation/lectures/'.$reading->id, 'completed' => $reading->completed_at !== null];
    }

    /** @return array<string, mixed>|null */
    public function nextModule(int $moduleId): ?array
    {
        $module = $this->module($moduleId);
        $next = DB::table('training_modules')->where('published', true)->where('position', '>', $module->position)->orderBy('position')->first();
        if (! $next) {
            return null;
        }
        $lesson = DB::table('lessons')->where('training_module_id', $next->id)->where('published', true)->orderBy('position')->first();

        return ['id' => $next->id, 'title' => $next->title, 'href' => $lesson ? '/formation/'.$lesson->id : '/formation'];
    }

    public function grant(int $userId, int $moduleId): void
    {
        DB::table('training_unlocks')->insertOrIgnore(['user_id' => $userId, 'module_id' => $moduleId, 'granted_at' => now()]);
        if ($next = $this->nextModule($moduleId)) {
            DB::table('training_unlocks')->insertOrIgnore(['user_id' => $userId, 'module_id' => $next['id'], 'granted_at' => now()]);
        }
    }
}
