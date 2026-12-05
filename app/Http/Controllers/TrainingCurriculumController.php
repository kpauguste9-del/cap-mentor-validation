<?php

namespace App\Http\Controllers;

use App\Services\TrainingCourse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TrainingCurriculumController extends Controller
{
    public function reading(Request $request, int $reading, TrainingCourse $course): Response
    {
        $row = $this->ownedReading($request, $reading, $course);

        return Inertia::render('formation-reading', ['reading' => ['id' => $row->id, 'title' => $row->title,
            'moduleId' => $row->module_id, 'completed' => DB::table('training_reading_progress')->where(['user_id' => $request->user()->id, 'reading_id' => $reading])->exists()],
            'modules' => $course->catalog($request->user()->id)]);
    }

    public function pdf(Request $request, int $reading, TrainingCourse $course): BinaryFileResponse
    {
        $row = $this->ownedReading($request, $reading, $course);
        abort_unless(Storage::disk('local')->exists($row->path), 404);

        return response()->file(Storage::disk('local')->path($row->path), ['Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'])->setPrivate();
    }

    public function completeReading(Request $request, int $reading, TrainingCourse $course): JsonResponse
    {
        $this->ownedReading($request, $reading, $course);
        DB::table('training_reading_progress')->insertOrIgnore(['user_id' => $request->user()->id,
            'reading_id' => $reading, 'completed_at' => now()]);

        return response()->json(['completed' => true]);
    }

    public function quiz(Request $request, int $module, TrainingCourse $course): Response
    {
        $course->guard($module, $request->user()->id);
        $quiz = $course->quiz($module);
        $questions = array_map(fn ($question) => array_intersect_key($question, array_flip(['id', 'prompt', 'options'])), $course->questions($quiz));
        $attempts = DB::table('training_attempts')->where('user_id', $request->user()->id)->where('quiz_id', $quiz->id);

        return Inertia::render('formation-quiz', ['quiz' => ['moduleId' => $module, 'version' => $quiz->version,
            'title' => $course->module($module)->title, 'passScore' => $quiz->pass_score, 'questions' => $questions,
            'passed' => $course->passed($module, $request->user()->id), 'bestScore' => $attempts->max('score'), 'attemptCount' => $attempts->count()],
            'modules' => $course->catalog($request->user()->id)]);
    }

    public function answer(Request $request, int $module, TrainingCourse $course): JsonResponse
    {
        $course->guard($module, $request->user()->id);
        $quiz = $course->quiz($module);
        $questions = $course->questions($quiz);
        $rules = ['version' => ['required', 'integer'],
            'answers' => ['required', 'array:'.implode(',', array_column($questions, 'id'))]];
        foreach ($questions as $question) {
            $rules['answers.'.$question['id']] = ['required', Rule::in(array_column($question['options'], 'id'))];
        }
        $data = $request->validate($rules);
        abort_unless((int) $data['version'] === $quiz->version, 409, 'Le quiz a été mis à jour. Rechargez la page avant de répondre.');
        $correct = count(array_filter($questions, fn ($q) => $data['answers'][$q['id']] === $q['correct']));
        $score = (int) floor(100 * $correct / max(1, count($questions)));
        $passed = $score >= $quiz->pass_score;
        $attempt = DB::transaction(function () use ($request, $quiz, $data, $score, $passed, $module, $course) {
            $id = DB::table('training_attempts')->insertGetId(['user_id' => $request->user()->id, 'quiz_id' => $quiz->id,
                'answers' => json_encode($data['answers'], JSON_THROW_ON_ERROR), 'score' => $score,
                'passed' => $passed, 'created_at' => now()]);
            if ($passed) {
                $course->grant($request->user()->id, $module);
            }

            return $id;
        });
        $reference = DB::table('training_readings')->where('module_id', $module)->whereNull('lesson_id')->orderBy('position')->first();
        $feedback = array_map(fn ($q) => ['id' => $q['id'], 'prompt' => $q['prompt'],
            'selected' => $data['answers'][$q['id']], 'correct' => $q['correct'], 'options' => $q['options'],
            'explanation' => $q['explanation'], 'page' => $q['page'] ?? null,
            'sourceHref' => $reference ? '/formation/lectures/'.$reference->id.'/pdf#page='.($q['page'] ?? 1) : null], $questions);

        return response()->json(['attemptId' => $attempt, 'score' => $score, 'passed' => $passed, 'passScore' => $quiz->pass_score,
            'alreadyValidated' => $course->passed($module, $request->user()->id), 'feedback' => $feedback,
            'next' => $passed ? $course->nextModule($module) : null, 'modules' => $course->catalog($request->user()->id)]);
    }

    private function ownedReading(Request $request, int $id, TrainingCourse $course): stdClass
    {
        $row = DB::table('training_readings')->where('id', $id)->firstOrFail();
        $course->guard($row->module_id, $request->user()->id);
        if ($row->lesson_id) {
            abort_unless(DB::table('lessons')->where('id', $row->lesson_id)->where('published', true)->exists(), 404);
        }

        return $row;
    }
}
