<?php

namespace App\Http\Controllers;

use App\Models\FeedbackImport;
use App\Models\FeedbackRecord;
use App\Models\MentorFeedback;
use App\Models\User;
use App\Services\Feedback\CsvReader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AdminFeedbackController extends Controller
{
    public function index(Request $request, ?string $import = null)
    {
        $preview = $import ? FeedbackImport::where('author_id', $request->user()->id)->findOrFail($import) : null;
        if ($preview && $preview->status === 'preview' && $preview->created_at->lt(now()->subDay())) {
            $preview->update(['payload' => [], 'status' => 'expired']);
            abort(410, 'Cet aperçu a expiré. Déposez à nouveau le CSV.');
        }

        return Inertia::render('admin/feedbacks', [
            'demoFiles' => $this->demoFiles(),
            'preview' => $preview ? ['id' => $preview->id, 'filename' => $preview->filename, 'status' => $preview->status, 'inserted' => $preview->inserted, 'duplicates' => $preview->duplicates, 'rows' => $preview->payload['rows'] ?? []] : null,
            'imports' => FeedbackImport::latest()->limit(10)->get()->map(fn ($batch) => ['id' => $batch->id, 'filename' => $batch->filename, 'status' => $batch->status, 'inserted' => $batch->inserted, 'duplicates' => $batch->duplicates]),
            'teachers' => User::where('role', 'enseignant')->whereNotNull('email_verified_at')->orderBy('name')->get(['id', 'name', 'email']),
            'gestures' => collect(config('coach.gestures'))->map(fn ($g, $key) => ['key' => $key, 'label' => $g['label']])->values(),
            'records' => FeedbackRecord::with('teacher:id,name')->latest()->paginate(25)->through(fn ($row) => ['id' => $row->id, 'teacher' => $row->teacher->name, 'content' => $row->content, 'source' => $row->source, 'observed_on' => $row->observed_on?->format('d/m/Y'), 'rating' => $row->rating, 'section' => $row->section, 'cycle' => $row->cycle, 'suggested_gesture' => $row->suggested_gesture, 'is_demo' => $row->is_demo, 'approved' => $row->mentor_feedback_id !== null]),
            'eef' => collect(glob(base_path('EEF/*.pdf')) ?: [])->map(fn ($file) => ['name' => basename($file), 'kb' => (int) ceil(filesize($file) / 1024), 'indexed' => DB::table('eef_documents')->where('filename', basename($file))->value('chunk_count')])->values(),
        ]);
    }

    public function preview(Request $request, CsvReader $reader)
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:2048', 'extensions:csv,txt']]);
        $file = $data['file'];
        $payload = $reader->read(file_get_contents($file->getRealPath()));
        FeedbackImport::where('status', 'preview')->where('created_at', '<', now()->subDay())->update(['payload' => encrypt('[]', false), 'status' => 'expired']);
        $batch = FeedbackImport::create(['id' => (string) Str::uuid(), 'author_id' => $request->user()->id, 'filename' => mb_substr(basename($file->getClientOriginalName()), 0, 180), 'payload' => $payload]);

        return redirect('/admin/feedbacks/imports/'.$batch->id);
    }

    public function confirm(Request $request, string $import)
    {
        $data = $request->validate(['selected' => ['required', 'array', 'min:1', 'max:1000'], 'selected.*' => ['required', 'integer', 'min:0', 'distinct'], 'teachers' => ['required', 'array'], 'teachers.*' => ['nullable', 'integer']]);
        DB::transaction(function () use ($request, $import, $data) {
            $batch = FeedbackImport::where('author_id', $request->user()->id)->lockForUpdate()->findOrFail($import);
            abort_unless($batch->status === 'preview' && $batch->created_at->gte(now()->subDay()), 409, 'Cet import est déjà traité ou expiré.');
            $teachers = User::where('role', 'enseignant')->whereNotNull('email_verified_at')->pluck('id')->all();
            $rows = $batch->payload['rows'];
            $inserted = 0;
            $duplicates = 0;
            foreach ($data['selected'] as $index) {
                $row = $rows[$index] ?? null;
                $teacher = (int) ($data['teachers'][$index] ?? 0);
                if (! $row || $row['issues'] !== [] || ! in_array($teacher, $teachers, true)) {
                    throw ValidationException::withMessages(['selected' => 'Vérifiez les lignes sélectionnées et choisissez un professeur vérifié pour chacune.']);
                }
                $account = User::whereKey($teacher)->lockForUpdate()->firstOrFail();
                if (($row['is_demo'] ?? false) && ! $account->is_feedback_demo) {
                    throw ValidationException::withMessages(['selected' => 'Une attribution fictive ne peut pas être transférée à un enseignant réel.']);
                }
                $external = $row['external_id'] ?? null;
                if ($external !== null) {
                    $owner = User::where('feedback_external_id', $external)->first();
                    if (($owner && $owner->id !== $account->id) || ($account->feedback_external_id !== null && $account->feedback_external_id !== $external)) {
                        throw ValidationException::withMessages(['selected' => 'Cet identifiant externe est déjà associé à un autre compte.']);
                    }
                    if (! $owner) {
                        if (str_starts_with($external, 'DEMO_') || $account->is_feedback_demo) {
                            throw ValidationException::withMessages(['selected' => 'Les identités de démonstration doivent être préparées par la commande dédiée.']);
                        }
                        $account->forceFill(['feedback_external_id' => $external])->save();
                    }
                }
                $fields = array_intersect_key($row, array_flip(['content', 'source', 'observed_on', 'rating', 'section', 'cycle']));
                $fingerprint = hash_hmac('sha256', json_encode([$teacher, $fields], JSON_UNESCAPED_UNICODE), config('app.key'));
                $record = new FeedbackRecord($fields + ['is_demo' => (bool) $account->is_feedback_demo, 'teacher_id' => $teacher, 'import_id' => $batch->id, 'fingerprint' => $fingerprint, 'suggested_gesture' => $row['suggested_gesture'], 'created_at' => now(), 'updated_at' => now()]);
                $count = DB::table('feedback_records')->insertOrIgnore($record->getAttributes());
                $inserted += $count;
                $duplicates += 1 - $count;
            }
            $batch->update(['status' => 'completed', 'inserted' => $inserted, 'duplicates' => $duplicates, 'payload' => []]);
        });

        return redirect('/admin/feedbacks/imports/'.$import);
    }

    public function approve(Request $request, int $record)
    {
        $data = $request->validate(['gesture' => ['required', Rule::in(array_keys(config('coach.gestures')))], 'setting' => ['required', 'string', 'min:8', 'max:120']]);
        DB::transaction(function () use ($record, $data, $request) {
            $row = FeedbackRecord::lockForUpdate()->findOrFail($record);
            abort_if($row->mentor_feedback_id !== null, 409, 'Ce retour a déjà été validé.');
            $feedback = MentorFeedback::create(['teacher_id' => $row->teacher_id, 'author_id' => $request->user()->id, 'gesture' => $data['gesture'], 'setting' => trim($data['setting']), 'observation' => $row->content]);
            $row->update(['mentor_feedback_id' => $feedback->id]);
        });

        return back();
    }

    public function template()
    {
        return response("\xEF\xBB\xBFIdentifiant externe;Email;Commentaire;Source;Date;Note;Groupe;Cycle\r\n;prof@example.org;Les explications sont claires.;élève;03/12/2026;4,5;Groupe A;Décembre\r\n", 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="modele-feedbacks.csv"']);
    }

    private function demoFiles(): array
    {
        $directory = storage_path('app/private/feedback-demo');
        if (! is_file($directory.'/manifest.json')) {
            return [];
        }
        $manifest = json_decode(file_get_contents($directory.'/manifest.json'), true);
        if (! is_array($manifest) || ! is_array($manifest['files'] ?? null)) {
            return [];
        }

        return array_values(array_filter($manifest['files'], fn ($file) => is_string($file) && preg_match('/^demo-feedbacks-[0-9]{3}\.csv$/D', $file) && is_file($directory.'/'.$file)));
    }

    public function demo(string $file)
    {
        abort_unless(in_array($file, $this->demoFiles(), true), 404);
        $path = storage_path('app/private/feedback-demo/'.$file);
        abort_unless(is_file($path), 404);

        return response()->download($path, $file, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function eef(string $file)
    {
        abort_unless(in_array($file, array_map('basename', glob(base_path('EEF/*.pdf')) ?: []), true), 404);

        return response()->file(base_path('EEF/'.$file), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }
}
