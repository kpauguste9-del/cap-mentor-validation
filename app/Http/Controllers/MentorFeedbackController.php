<?php

namespace App\Http\Controllers;

use App\Models\MentorFeedback;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Retours de l'équipe pédagogique. Ils orientent les prochaines situations
 * générées pour le professeur et ne lui sont jamais présentés.
 */
class MentorFeedbackController extends Controller
{
    public function index(): Response
    {
        /** @var array<string, array{label: string}> $catalog */
        $catalog = config('coach.gestures');
        $gestures = array_map(
            fn (string $key) => ['key' => $key, 'label' => $catalog[$key]['label']],
            array_keys($catalog),
        );

        return Inertia::render('accompagnement', [
            'gestures' => $gestures,
            'teachers' => User::where('role', 'enseignant')->whereNotNull('email_verified_at')
                ->orderBy('name')->limit(500)->get(['id', 'name', 'email']),
            'feedback' => MentorFeedback::with(['teacher:id,name', 'author:id,name'])
                ->latest()->orderByDesc('id')->limit(50)->get()
                ->map(fn (MentorFeedback $item) => [
                    'id' => $item->id,
                    'teacher' => $item->teacher->name,
                    'author' => $item->author?->name,
                    'gesture' => config('coach.gestures.'.$item->gesture.'.label'),
                    'setting' => $item->setting,
                    'observation' => $item->observation,
                    'used' => $item->used_at !== null,
                    'created_at' => $item->created_at->toIso8601String(),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'teacher_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'enseignant')],
            'gesture' => ['required', Rule::in(array_keys(config('coach.gestures')))],
            'setting' => ['required', 'string', 'min:8', 'max:120'],
            'observation' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'teacher_id' => 'professeur',
            'gesture' => 'geste',
            'setting' => 'cadre de la situation',
        ]);

        MentorFeedback::create($data + ['author_id' => $request->user()->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Retour enregistré. Il orientera la prochaine situation du professeur.']);

        return back();
    }

    public function destroy(MentorFeedback $feedback): RedirectResponse
    {
        abort_if($feedback->used_at !== null, 409, 'Ce retour a déjà servi à générer une situation.');
        $feedback->delete();

        return back();
    }
}
