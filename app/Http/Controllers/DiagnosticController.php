<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DiagnosticController extends Controller
{
    public function show(Request $request): Response
    {
        $version = config('diagnostic.version');
        $answers = DB::table('diagnostic_answers')->where('user_id', $request->user()->id)
            ->where('version', $version)->pluck('choice', 'situation');
        $reviews = [];
        $next = null;
        $situations = config('diagnostic.situations');
        foreach ($situations as $id => $situation) {
            if ($answers->has($id)) {
                [$choice, $advice] = $situation['choices'][$answers[$id]];
                $reviews[] = ['title' => $situation['title'], 'choice' => $choice, 'advice' => $advice];
            } elseif ($next === null) {
                $next = ['id' => $id, 'title' => $situation['title'], 'prompt' => $situation['prompt'],
                    'choices' => array_map(fn ($entry) => $entry[0], $situation['choices'])];
            }
        }

        return Inertia::render('diagnostic', ['version' => $version, 'total' => count($situations), 'next' => $next, 'reviews' => $reviews]);
    }

    public function answer(Request $request, string $situation): RedirectResponse
    {
        $catalog = config('diagnostic.situations');
        abort_unless(isset($catalog[$situation]), 404);
        $data = $request->validate([
            'version' => ['required', 'integer', Rule::in([config('diagnostic.version')])],
            'choice' => ['required', Rule::in(array_keys($catalog[$situation]['choices']))],
        ]);
        $key = ['user_id' => $request->user()->id, 'version' => config('diagnostic.version'), 'situation' => $situation];
        $inserted = DB::table('diagnostic_answers')->insertOrIgnore($key + ['choice' => $data['choice'], 'answered_at' => now()]);
        if (! $inserted && DB::table('diagnostic_answers')->where($key)->value('choice') !== $data['choice']) {
            return back()->withErrors(['choice' => 'Une réponse a déjà été enregistrée pour cette situation. Actualisez la page.']);
        }

        return to_route('diagnostic.show');
    }
}
