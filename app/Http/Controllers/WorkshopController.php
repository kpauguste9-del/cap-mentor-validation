<?php

namespace App\Http\Controllers;

use App\Models\AssistantThread;
use App\Services\Knowledge\Assistant;
use App\Services\Knowledge\LatexConverter;
use App\Services\Latex\Compiler;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkshopController extends Controller
{
    private const TEMPLATES = ['fiche' => 'Fiche de cours', 'exercices' => 'Exercices', 'correction' => 'Correction', 'evaluation' => 'Évaluation', 'revision' => 'Fiche de révision', 'seance' => 'Support de séance'];

    private function owned(Request $request): Builder
    {
        return DB::table('latex_projects')->where('user_id', $request->user()->id);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('atelier', [
            'templates' => self::TEMPLATES,
            'projects' => $this->owned($request)->orderByDesc('updated_at')->get(['id', 'title', 'revision', 'updated_at']),
            'documents' => DB::table('knowledge_documents')->where('user_id', $request->user()->id)
                ->orderByDesc('updated_at')->get(['id', 'title', 'origin', 'chunk_count']),
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => 'required|string|max:180', 'template' => ['sometimes', 'required', Rule::in(array_keys(self::TEMPLATES))]]);
        $id = DB::transaction(function () use ($request, $data) {
            $id = $this->owned($request)->insertGetId(['user_id' => $request->user()->id, 'title' => $data['title'], 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('latex_versions')->insert(['project_id' => $id, 'revision' => 1, 'source' => file_get_contents(resource_path('latex/'.($data['template'] ?? 'fiche').'.tex')), 'created_at' => now()]);

            return $id;
        });

        return to_route('atelier.show', $id);
    }

    public function show(Request $request, int $project): Response
    {
        $row = $this->owned($request)->where('id', $project)->firstOrFail(['id', 'title', 'revision']);
        $source = DB::table('latex_versions')->where(['project_id' => $project, 'revision' => $row->revision])->value('source');

        $build = DB::table('latex_builds')->where('project_id', $project)->where('status', 'reussi')->latest('id')->first(['id', 'revision', 'source_hash']);
        $thread = AssistantThread::where('user_id', $request->user()->id)->where('project_id', $project)->latest('updated_at')->first();

        return Inertia::render('projet', [
            'project' => $row,
            'source' => $source,
            'pdf' => $build ? ['url' => '/atelier/'.$project.'/pdf/'.$build->id, 'revision' => $build->revision, 'current' => $build->source_hash === hash('sha256', $source)] : null,
            'messages' => $thread !== null ? $thread->messages : [],
            'documents' => DB::table('knowledge_documents')->where('user_id', $request->user()->id)
                ->orderByDesc('updated_at')->get(['id', 'title']),
            'compiler' => (bool) config('latex.enabled'),
        ]);
    }

    public function save(Request $request, int $project): RedirectResponse
    {
        $this->owned($request)->where('id', $project)->firstOrFail();
        $data = $request->validate(['title' => 'required|string|max:180', 'revision' => 'required|integer|min:1', 'source' => 'required|string|max:200000']);
        $written = DB::transaction(function () use ($request, $project, $data) {
            $next = $data['revision'] + 1;
            $changed = $this->owned($request)->where('id', $project)->where('revision', $data['revision'])
                ->update(['title' => $data['title'], 'revision' => $next, 'updated_at' => now()]);
            if ($changed) {
                DB::table('latex_versions')->insert(['project_id' => $project, 'revision' => $next, 'source' => $data['source'], 'created_at' => now()]);
            }

            return $changed;
        });

        return $written ? to_route('atelier.show', $project) : back()->withErrors(['revision' => 'Une version plus récente existe. Conservez vos modifications avant de recharger.']);
    }

    public function download(Request $request, int $project, int $revision): \Illuminate\Http\Response
    {
        $this->owned($request)->where('id', $project)->firstOrFail();
        $version = DB::table('latex_versions')->where(['project_id' => $project, 'revision' => $revision])->firstOrFail();

        return response($version->source, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="fiche-v'.$revision.'.tex"', 'Cache-Control' => 'private, no-store']);
    }

    /** Compile le contenu de l'éditeur, enregistré ou non. */
    public function compile(Request $request, int $project, Compiler $compiler): JsonResponse
    {
        $row = $this->owned($request)->where('id', $project)->firstOrFail(['id', 'revision']);
        $data = $request->validate(['source' => 'required|string|max:200000']);
        $result = $compiler->compile($project, $row->revision, $data['source']);

        return response()->json($result + ['pdf' => $result['status'] === 'reussi' ? '/atelier/'.$project.'/pdf/'.$result['id'] : null]);
    }

    public function pdf(Request $request, int $project, int $build): StreamedResponse
    {
        $this->owned($request)->where('id', $project)->firstOrFail();
        $path = DB::table('latex_builds')->where(['project_id' => $project, 'id' => $build])->whereNotNull('pdf_path')->value('pdf_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'fiche-'.$project.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:",
        ], 'inline');
    }

    /** Agent de l'atelier : recherche dans la bibliothèque et propose du LaTeX. */
    public function agent(Request $request, int $project, Assistant $assistant): JsonResponse
    {
        $userId = $request->user()->id;
        $row = $this->owned($request)->where('id', $project)->firstOrFail(['id', 'title']);
        $data = $request->validate([
            'question' => 'required|string|min:2|max:1500',
            'source' => 'nullable|string|max:200000',
            'log' => 'nullable|string|max:40000',
        ]);
        $thread = AssistantThread::current($userId, $project);
        $reply = $assistant->reply(
            $userId,
            $data['question'],
            $thread->history(),
            ['title' => $row->title, 'source' => $data['source'] ?? DB::table('latex_versions')
                ->where('project_id', $project)->orderByDesc('revision')->value('source') ?? ''],
            null,
            $data['log'] ?? null,
        );
        $thread->record(['role' => 'user', 'text' => $data['question']], $reply);

        return response()->json(['message' => $reply]);
    }

    public function forget(Request $request, int $project): JsonResponse
    {
        $this->owned($request)->where('id', $project)->firstOrFail();
        AssistantThread::where('user_id', $request->user()->id)->where('project_id', $project)->delete();

        return response()->json(['ok' => true]);
    }

    /** Crée une fiche à partir d'un document de la bibliothèque (sortie MinerU comprise). */
    public function import(Request $request, LatexConverter $converter): RedirectResponse
    {
        $userId = $request->user()->id;
        $data = $request->validate(['document' => 'required|integer']);
        $document = DB::table('knowledge_documents')->where('user_id', $userId)->where('id', $data['document'])->firstOrFail(['title', 'markdown', 'latex_source']);
        // Une source TeX conserve son préambule, ses macros et sa mise en forme.
        $source = $document->latex_source ?? $converter->document($document->title, $converter->toLatex($document->markdown));
        if (mb_strlen($source) > 200000) {
            return back()->withErrors(['document' => 'Ce document est trop long pour une fiche. Importez un chapitre à la fois.']);
        }

        $id = DB::transaction(function () use ($userId, $document, $source) {
            $id = DB::table('latex_projects')->insertGetId(['user_id' => $userId, 'title' => mb_substr($document->title, 0, 180), 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('latex_versions')->insert(['project_id' => $id, 'revision' => 1, 'source' => $source, 'created_at' => now()]);

            return $id;
        });

        return to_route('atelier.show', $id);
    }
}
