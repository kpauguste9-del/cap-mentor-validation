<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrainingCurriculumTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{module: int, lesson: int, reading: int, quiz: int}> */
    private array $modules;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::disk('local')->put('training/test.mp4', 'private video');
        Storage::disk('local')->put('training/test.pdf', '%PDF-1.4 private reading');
        $this->modules = [];
        foreach ([0, 1, 8] as $position) {
            $module = DB::table('training_modules')->insertGetId(['slug' => 'module-'.$position, 'position' => $position,
                'title' => 'Module '.$position, 'summary' => 'Objectifs', 'published' => true]);
            $lesson = DB::table('lessons')->insertGetId(['module' => 'Module '.$position, 'training_module_id' => $module,
                'title' => 'Capsule '.$position, 'objective' => 'Objectif', 'transcript' => 'Texte', 'video' => 'training/test.mp4', 'published' => true]);
            $reading = DB::table('training_readings')->insertGetId(['module_id' => $module, 'title' => 'Fiche '.$position,
                'path' => 'training/test.pdf', 'import_key' => 'reading-'.$position]);
            $questions = array_map(fn ($index) => ['id' => 'q'.$index, 'prompt' => 'Question '.$index,
                'options' => [['id' => 'a', 'text' => 'Action utile'], ['id' => 'b', 'text' => 'Autre action']],
                'correct' => 'a', 'explanation' => 'Explication pédagogique.', 'page' => 1], range(1, 5));
            $quiz = DB::table('training_quizzes')->insertGetId(['module_id' => $module, 'version' => 1, 'pass_score' => 80,
                'questions' => json_encode($questions)]);
            $this->modules[] = compact('module', 'lesson', 'reading', 'quiz');
        }
    }

    private function answer(int $index, int $correct = 5, int $version = 1): array
    {
        $answers = [];
        for ($i = 1; $i <= 5; $i++) {
            $answers['q'.$i] = $i <= $correct ? 'a' : 'b';
        }

        return ['version' => $version, 'answers' => $answers];
    }

    public function test_private_programme_and_no_answer_key_before_submission(): void
    {
        $first = $this->modules[0];
        $this->get('/formation')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/formation')->assertInertia(fn (Assert $p) => $p
            ->has('modules', 3)->where('modules.0.locked', false)->where('modules.1.locked', true)->where('modules.2.locked', true));
        $this->get('/formation/modules/'.$first['module'].'/quiz')->assertInertia(fn (Assert $p) => $p
            ->has('quiz.questions', 5)->missing('quiz.questions.0.correct')->missing('quiz.questions.0.explanation'));
        $this->get('/formation/'.$first['lesson'])->assertOk();
        $this->get('/formation/'.$first['lesson'].'/video')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/formation/lectures/'.$first['reading'].'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_locked_module_is_guarded_on_all_direct_endpoints(): void
    {
        $this->actingAs(User::factory()->create());
        $next = $this->modules[1];
        foreach (['/formation/'.$next['lesson'], '/formation/'.$next['lesson'].'/video',
            '/formation/lectures/'.$next['reading'], '/formation/lectures/'.$next['reading'].'/pdf',
            '/formation/modules/'.$next['module'].'/quiz'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->putJson('/formation/'.$next['lesson'].'/progression', ['seconds' => 20, 'completed' => true])->assertForbidden();
        $this->putJson('/formation/lectures/'.$next['reading'].'/progression')->assertForbidden();
        $this->postJson('/formation/modules/'.$next['module'].'/quiz', $this->answer(1))->assertForbidden();
        $this->assertDatabaseCount('training_attempts', 0);
    }

    public function test_score_controls_unlock_and_previous_success_is_never_revoked(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $url = '/formation/modules/'.$this->modules[0]['module'].'/quiz';
        $this->postJson($url, $this->answer(0, 3))->assertOk()->assertJsonPath('score', 60)->assertJsonPath('passed', false)
            ->assertJsonPath('next', null)->assertJsonPath('feedback.0.explanation', 'Explication pédagogique.');
        $this->get('/formation/'.$this->modules[1]['lesson'])->assertForbidden();
        $this->postJson($url, $this->answer(0, 4))->assertOk()->assertJsonPath('score', 80)->assertJsonPath('passed', true)
            ->assertJsonPath('next.id', $this->modules[1]['module'])->assertJsonPath('modules.1.locked', false);
        $this->get('/formation/'.$this->modules[1]['lesson'])->assertOk();
        $this->get('/formation/'.$this->modules[2]['lesson'])->assertForbidden();
        $this->postJson($url, $this->answer(0, 0))->assertOk()->assertJsonPath('passed', false)->assertJsonPath('alreadyValidated', true);
        $this->get('/formation/'.$this->modules[0]['lesson'])->assertOk();
        $this->get('/formation/'.$this->modules[1]['lesson'])->assertOk();
        $old = DB::table('training_quizzes')->where('id', $this->modules[0]['quiz'])->first();
        DB::table('training_quizzes')->insert(['module_id' => $old->module_id, 'version' => 2, 'pass_score' => 80, 'questions' => $old->questions]);
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('quiz.version', 2)->where('quiz.passed', true));
        $this->get('/formation/'.$this->modules[1]['lesson'])->assertOk();
        $this->actingAs(User::factory()->create())->get('/formation/'.$this->modules[1]['lesson'])->assertForbidden();
        $this->assertDatabaseCount('training_attempts', 3);
    }

    public function test_invalid_answers_or_stale_version_cannot_record_an_attempt(): void
    {
        $this->actingAs(User::factory()->create());
        $url = '/formation/modules/'.$this->modules[0]['module'].'/quiz';
        $this->postJson($url, ['version' => 1, 'answers' => ['q1' => 'a']])->assertUnprocessable();
        $data = $this->answer(0);
        $data['answers']['q1'] = 'fake';
        $this->postJson($url, $data)->assertUnprocessable();
        $data = $this->answer(0);
        $data['answers']['bonus'] = 'a';
        $this->postJson($url, $data)->assertUnprocessable();
        $this->postJson($url, $this->answer(0, 5, 999))->assertConflict();
        $this->assertDatabaseCount('training_attempts', 0);
    }

    public function test_reading_and_video_completion_are_permanent_and_per_account(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $first = $this->modules[0];
        $reading = '/formation/lectures/'.$first['reading'];
        $this->putJson($reading.'/progression')->assertOk();
        $this->putJson($reading.'/progression')->assertOk();
        $this->get($reading)->assertInertia(fn (Assert $p) => $p->where('reading.completed', true));
        $this->assertDatabaseCount('training_reading_progress', 1);
        $lesson = '/formation/'.$first['lesson'];
        $this->putJson($lesson.'/progression', ['seconds' => 70, 'completed' => true])->assertNoContent();
        $this->putJson($lesson.'/progression', ['seconds' => 3, 'completed' => false])->assertNoContent();
        $this->get($lesson)->assertInertia(fn (Assert $p) => $p->where('seconds', 3)->where('lesson.completed', true));
        $this->actingAs(User::factory()->create());
        $this->get($lesson)->assertInertia(fn (Assert $p) => $p->where('seconds', 0)->where('lesson.completed', false));
        $this->get($reading)->assertInertia(fn (Assert $p) => $p->where('reading.completed', false));
        DB::table('training_modules')->where('id', $first['module'])->update(['published' => false]);
        $this->get($lesson)->assertNotFound();
        $this->get($reading.'/pdf')->assertNotFound();
    }

    public function test_withdrawn_lesson_also_hides_its_associated_readings(): void
    {
        $first = $this->modules[0];
        DB::table('training_readings')->where('id', $first['reading'])->update(['lesson_id' => $first['lesson']]);
        DB::table('lessons')->where('id', $first['lesson'])->update(['published' => false]);
        $this->actingAs(User::factory()->create());
        $this->get('/formation/lectures/'.$first['reading'].'/pdf')->assertNotFound();
        $this->get('/formation')->assertInertia(fn (Assert $p) => $p->where('modules.0.readingCount', 0));
    }
}
