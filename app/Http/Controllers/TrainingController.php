<?php

namespace App\Http\Controllers;

use App\Services\TrainingCourse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TrainingController extends Controller
{
    public function index(Request $request): Response
    {
        $lessons = DB::table('lessons')->where('published', true)->whereNull('training_module_id')
            ->leftJoin('lesson_progress as p', function ($join) use ($request) {
                $join->on('p.lesson_id', '=', 'lessons.id')->where('p.user_id', $request->user()->id);
            })->orderBy('module')->orderBy('lessons.id')
            ->get(['lessons.id', 'module', 'title', 'objective', 'p.seconds']);

        return Inertia::render('formation', ['lessons' => $lessons, 'canManage' => Gate::allows('publish-training'),
            'modules' => app(TrainingCourse::class)->catalog($request->user()->id)]);
    }

    private function published(int $lesson): \stdClass
    {
        $row = DB::table('lessons')->where('id', $lesson)->where('published', true)->firstOrFail();
        if ($row->training_module_id) {
            app(TrainingCourse::class)->guard($row->training_module_id, (int) auth()->id());
        }

        return $row;
    }

    public function show(Request $request, int $lesson): Response
    {
        $row = $this->published($lesson);
        $seconds = DB::table('lesson_progress')->where(['user_id' => $request->user()->id, 'lesson_id' => $lesson])->value('seconds');

        return Inertia::render('lecon', ['lesson' => ['id' => $lesson, 'title' => $row->title, 'module' => $row->module,
            'moduleId' => $row->training_module_id, 'objective' => $row->objective, 'transcript' => $row->transcript,
            'transcriptLabel' => $row->transcript_label, 'hasVideo' => (bool) $row->video,
            'completed' => DB::table('lesson_progress')->where(['user_id' => $request->user()->id, 'lesson_id' => $lesson])->whereNotNull('completed_at')->exists(),
            'readings' => DB::table('training_readings')->where('module_id', $row->training_module_id)
                ->where(fn ($query) => $query->where('lesson_id', $lesson)->orWhereNull('lesson_id'))->orderBy('position')->get(['id', 'title'])],
            'seconds' => $seconds ?? 0, 'modules' => app(TrainingCourse::class)->catalog($request->user()->id)]);
    }

    public function video(int $lesson): BinaryFileResponse
    {
        $row = $this->published($lesson);
        abort_unless($row->video && Storage::disk('local')->exists($row->video), 404);

        return response()->file(Storage::disk('local')->path($row->video), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'])->setPrivate();
    }

    public function progress(Request $request, int $lesson): \Illuminate\Http\Response
    {
        $row = $this->published($lesson);
        abort_unless($row->video, 404);
        $data = $request->validate(['seconds' => 'required|integer|min:0|max:86400', 'completed' => 'sometimes|boolean']);
        DB::table('lesson_progress')->upsert([['user_id' => $request->user()->id, 'lesson_id' => $lesson, 'seconds' => $data['seconds'],
            'completed_at' => ! empty($data['completed']) ? now() : null, 'updated_at' => now()]], ['user_id', 'lesson_id'], ['seconds', 'updated_at']);
        if (! empty($data['completed'])) {
            DB::table('lesson_progress')->where(['user_id' => $request->user()->id, 'lesson_id' => $lesson])->whereNull('completed_at')->update(['completed_at' => now()]);
        }

        return response()->noContent();
    }

    public function manage(): Response
    {
        return Inertia::render('formation-admin', ['lessons' => DB::table('lessons')->orderByDesc('id')->select(['id', 'title', 'published'])->selectRaw('case when video is null then 0 else 1 end as has_video')->get()]);
    }

    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => 'required|string|max:200', 'module' => 'required|string|max:160', 'objective' => 'required|string|max:3000', 'transcript' => 'required|string|max:60000', 'video' => 'nullable|file|mimetypes:video/mp4,video/webm|max:102400']);
        $path = $request->file('video')?->store('capsules', 'local');
        abort_if($path === false, 503);
        try {
            DB::table('lessons')->insert([...$data, 'video' => $path, 'author_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return to_route('formation.manage');
    }

    public function attach(Request $request, int $lesson): RedirectResponse
    {
        $request->validate(['video' => 'required|file|mimetypes:video/mp4,video/webm|max:102400']);
        $row = DB::table('lessons')->where('id', $lesson)->firstOrFail();
        abort_if($row->video || $row->published, 409);
        $path = $request->file('video')->store('capsules', 'local');
        abort_if($path === false, 503);
        try {
            $changed = DB::table('lessons')->where('id', $lesson)->whereNull('video')->where('published', false)
                ->update(['video' => $path, 'updated_at' => now()]);
            abort_unless($changed === 1, 409);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return to_route('formation.manage');
    }

    public function publish(Request $request, int $lesson): RedirectResponse
    {
        $data = $request->validate(['published' => 'required|boolean']);
        DB::table('lessons')->where('id', $lesson)->firstOrFail();
        DB::table('lessons')->where('id', $lesson)->update(['published' => $data['published'], 'updated_at' => now()]);

        return to_route('formation.manage');
    }
}
