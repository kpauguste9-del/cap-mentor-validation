<?php

namespace App\Http\Controllers;

use App\Models\AssistantThread;
use App\Services\Knowledge\Assistant;
use App\Services\Knowledge\DocumentImporter;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** Bibliothèque privée et agent documentaire (RAG). */
class KnowledgeController extends Controller
{
    public function index(Request $request, DocumentImporter $importer): Response
    {
        $thread = AssistantThread::where('user_id', $request->user()->id)->where('channel', 'bibliotheque')->latest('updated_at')->first();

        return Inertia::render('bibliotheque', [
            'documents' => $this->documents($request->user()->id),
            'thread' => $thread ? ['id' => $thread->id, 'messages' => $thread->messages] : null,
            'engine' => [
                'mineru' => $importer->mineruAvailable(),
                'embeddings' => config('knowledge.embedding_driver'),
                'answers' => config('knowledge.answer_driver'),
            ],
        ]);
    }

    public function store(Request $request, DocumentImporter $importer, KnowledgeBase $knowledge): RedirectResponse
    {
        $userId = $request->user()->id;
        $data = $request->validate([
            'file' => ['required_without:text', 'nullable', 'file', 'max:'.config('knowledge.max_upload_kb'), 'extensions:pdf,md,markdown,txt,tex,zip'],
            'text' => ['required_without:file', 'nullable', 'string', 'max:'.config('knowledge.max_markdown_chars')],
            'title' => ['nullable', 'string', 'max:180'],
        ]);
        if (DB::table('knowledge_documents')->where('user_id', $userId)->count() >= config('knowledge.max_documents')) {
            return back()->withErrors(['file' => 'Votre bibliothèque est pleine. Supprimez un document avant d’en ajouter un autre.']);
        }

        @set_time_limit((int) config('knowledge.mineru_timeout') + 60);
        try {
            $read = isset($data['file'])
                ? $importer->read($data['file'])
                : ['origin' => 'markdown', 'markdown' => trim($data['text']), 'notice' => null];
        } catch (RuntimeException $exception) {
            return back()->withErrors(['file' => $exception->getMessage()]);
        }
        if (trim($read['markdown']) === '') {
            return back()->withErrors(['file' => 'Ce document ne contient aucun texte exploitable.']);
        }

        $title = trim($data['title'] ?? '') ?: (isset($data['file'])
            ? pathinfo($data['file']->getClientOriginalName(), PATHINFO_FILENAME)
            : (preg_match('/^#\s+(.+)$/m', $read['markdown'], $m) ? $m[1] : 'Note du '.now()->format('d/m/Y')));

        $id = DB::table('knowledge_documents')->insertGetId([
            'user_id' => $userId,
            'title' => mb_substr($title, 0, 180),
            'origin' => $read['origin'],
            'status' => 'en_cours',
            'markdown' => $read['markdown'],
            'latex_source' => $read['latex_source'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $count = $knowledge->index($id, $userId, $read['markdown']);

        return back()->with('status', trim('« '.$title.' » est indexé en '.$count.' passage'.($count > 1 ? 's' : '').'. '.($read['notice'] ?? '')));
    }

    public function show(Request $request, int $document): JsonResponse
    {
        $row = DB::table('knowledge_documents')->where('user_id', $request->user()->id)->where('id', $document)
            ->firstOrFail(['id', 'title', 'origin', 'markdown', 'chunk_count', 'updated_at']);

        return response()->json($row);
    }

    public function destroy(Request $request, int $document): RedirectResponse
    {
        DB::table('knowledge_documents')->where('user_id', $request->user()->id)->where('id', $document)->delete();

        return back()->with('status', 'Le document et ses passages ont été supprimés.');
    }

    public function ask(Request $request, Assistant $assistant): JsonResponse
    {
        $userId = $request->user()->id;
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:1500'],
            'documents' => ['nullable', 'array', 'max:50'],
            'documents.*' => ['integer', Rule::exists('knowledge_documents', 'id')->where('user_id', $userId)],
        ]);
        $thread = AssistantThread::current($userId, null);
        $reply = $assistant->reply($userId, $data['question'], $thread->history(), null, ($data['documents'] ?? null) ?: null);
        $thread->record(['role' => 'user', 'text' => $data['question']], $reply);

        return response()->json(['thread' => $thread->id, 'message' => $reply]);
    }

    public function reset(Request $request): JsonResponse
    {
        AssistantThread::where('user_id', $request->user()->id)->where('channel', 'bibliotheque')->delete();

        return response()->json(['ok' => true]);
    }

    /** @return list<array<string, mixed>> */
    private function documents(int $userId): array
    {
        return array_values(DB::table('knowledge_documents')->where('user_id', $userId)->orderByDesc('updated_at')
            ->get(['id', 'title', 'origin', 'status', 'chunk_count', 'embedding_model', 'updated_at'])
            ->map(fn ($d) => (array) $d)->all());
    }
}
