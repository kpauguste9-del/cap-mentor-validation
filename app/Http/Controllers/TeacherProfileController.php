<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeacherProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $profile = DB::table('teacher_profiles')->where('user_id', $request->user()->id)
            ->first(['experience', 'years', 'objective', 'revision']);

        return Inertia::render('dashboard', [
            'profile' => $profile,
            'lessonCount' => DB::table('lessons')->where('published', true)->count(),
            'projectCount' => DB::table('latex_projects')->where('user_id', $request->user()->id)->count(),
            'documentCount' => DB::table('knowledge_documents')->where('user_id', $request->user()->id)->count(),
            'recentProjects' => DB::table('latex_projects')->where('user_id', $request->user()->id)
                ->orderByDesc('updated_at')->limit(3)->get(['id', 'title', 'revision', 'updated_at']),
            'teacher' => $request->user()->name,
            'features' => [
                'coach' => (bool) config('coach.enabled'),
                'simulation' => (bool) config('simulation.enabled'),
                'voice' => (bool) config('simulation.voice_enabled'),
            ],
            'diagnostic' => [
                'total' => count(config('diagnostic.situations')),
                'answered' => DB::table('diagnostic_answers')->where('user_id', $request->user()->id)
                    ->where('version', config('diagnostic.version'))->count(),
            ],
        ]);
    }

    public function draft(Request $request): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'experience' => ['nullable', Rule::in(['debut', 'pratique'])],
            'years' => ['exclude_unless:experience,pratique', 'nullable', 'integer', 'between:0,80'],
            'objective' => ['nullable', Rule::in(['confiance', 'comprehension', 'feedback'])],
        ]);
        $revision = (int) $data['revision'];
        $userId = $request->user()->id;
        $values = [
            'experience' => $data['experience'] ?? null,
            'years' => $data['years'] ?? null,
            'objective' => $data['objective'] ?? null,
            'updated_at' => now(),
            'revision' => $revision + 1,
        ];
        $profiles = DB::table('teacher_profiles');
        $written = $revision === 0
            ? $profiles->insertOrIgnore($values + ['user_id' => $userId, 'created_at' => now()])
            : $profiles->where('user_id', $userId)->where('revision', $revision)->update($values);
        if (! $written) {
            return response()->json(['message' => 'Le profil a changé dans une autre fenêtre.'], 409);
        }

        return response()->json(['revision' => $revision + 1]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'experience' => ['required', Rule::in(['debut', 'pratique'])],
            'years' => ['exclude_unless:experience,pratique', 'required', 'integer', 'between:0,80'],
            'objective' => ['nullable', Rule::in(['confiance', 'comprehension', 'feedback'])],
        ]);
        $now = now();
        DB::table('teacher_profiles')->upsert([[
            'user_id' => $request->user()->id,
            'experience' => $data['experience'],
            'years' => $data['years'] ?? null,
            'objective' => $data['objective'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['user_id'], ['experience', 'years', 'objective', 'updated_at', 'revision' => DB::raw('teacher_profiles.revision + 1')]);

        return to_route('dashboard');
    }
}
