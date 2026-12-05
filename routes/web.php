<?php

use App\Http\Controllers\AdminFeedbackController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\CoachController;
use App\Http\Controllers\DiagnosticController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\KnowledgeController;
use App\Http\Controllers\MentorFeedbackController;
use App\Http\Controllers\MentorSimulationController;
use App\Http\Controllers\ModelControlController;
use App\Http\Controllers\TeacherProfileController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingCurriculumController;
use App\Http\Controllers\WorkshopController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/modele/etat', [ModelControlController::class, 'status'])->middleware('throttle:60,1');
    Route::post('/modele/activer', [ModelControlController::class, 'activate'])->middleware('throttle:6,1');
});

Route::middleware(['auth', 'verified'])->controller(AgentController::class)->prefix('mentor')->group(function () {
    Route::get('/', 'index')->name('mentor.index');
    Route::post('/questions', 'ask')->middleware('throttle:20,1');
    Route::delete('/conversation', 'reset');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [TeacherProfileController::class, 'show'])->name('dashboard');
    Route::get('diagnostic', [DiagnosticController::class, 'show'])->name('diagnostic.show');
    Route::post('diagnostic/{situation}', [DiagnosticController::class, 'answer'])->name('diagnostic.answer');
    Route::patch('mon-parcours/brouillon', [TeacherProfileController::class, 'draft'])->name('parcours.draft');
    Route::put('mon-parcours', [TeacherProfileController::class, 'save'])->name('parcours.save');
});

require __DIR__.'/settings.php';

Route::middleware(['auth', 'verified'])->controller(TrainingCurriculumController::class)->prefix('formation')->group(function () {
    Route::get('/lectures/{reading}', 'reading')->whereNumber('reading');
    Route::get('/lectures/{reading}/pdf', 'pdf')->whereNumber('reading');
    Route::put('/lectures/{reading}/progression', 'completeReading')->whereNumber('reading');
    Route::get('/modules/{module}/quiz', 'quiz')->whereNumber('module');
    Route::post('/modules/{module}/quiz', 'answer')->whereNumber('module')->middleware('throttle:20,1');
});

Route::middleware(['auth', 'verified'])->controller(TrainingController::class)->group(function () {
    Route::get('/formation', 'index')->name('formation.index');
    Route::middleware('can:publish-training')->group(function () {
        Route::get('/formation/gestion', 'manage')->name('formation.manage');
        Route::post('/formation/gestion', 'create');
        Route::post('/formation/gestion/{lesson}/video', 'attach')->whereNumber('lesson');
        Route::put('/formation/gestion/{lesson}', 'publish')->whereNumber('lesson');
    });
    Route::get('/formation/{lesson}', 'show')->whereNumber('lesson');
    Route::get('/formation/{lesson}/video', 'video')->whereNumber('lesson');
    Route::put('/formation/{lesson}/progression', 'progress')->whereNumber('lesson');
});

Route::middleware(['auth', 'verified'])->controller(WorkshopController::class)->group(function () {
    Route::get('/atelier', 'index');
    Route::post('/atelier', 'create');
    Route::get('/atelier/{project}', 'show')->whereNumber('project')->name('atelier.show');
    Route::put('/atelier/{project}', 'save')->whereNumber('project');
    Route::get('/atelier/{project}/sources/{revision}', 'download')->whereNumber(['project', 'revision']);
});

Route::middleware(['auth', 'verified', 'throttle:30,1'])
    ->controller(MentorSimulationController::class)->prefix('simulation')->group(function () {
        Route::get('/', 'index')->name('simulation.index');
        Route::post('/', 'create');
        Route::post('/{simulation}/transcription', 'transcribe')->whereUuid('simulation');
        Route::post('/{simulation}/tour', 'turn')->whereUuid('simulation');
        Route::post('/{simulation}/scenario', 'suggest')->whereUuid('simulation');
        Route::post('/{simulation}/scenario/lancer', 'launchSuggestion')->whereUuid('simulation');
        Route::post('/{simulation}/bilan', 'finish')->whereUuid('simulation');
        Route::get('/{simulation}/audio/{message}', 'audio')->whereUuid('simulation')->whereNumber('message');
        Route::delete('/{simulation}', 'destroy')->whereUuid('simulation');
    });

Route::middleware(['auth', 'verified', 'throttle:30,1'])
    ->controller(CoachController::class)->prefix('coach')->group(function () {
        Route::get('/', 'index')->name('coach.index');
        Route::post('/', 'store');
        Route::post('/{conversation}/reponse', 'reply')->whereUuid('conversation');
        Route::post('/{conversation}/entrainement', 'train')->whereUuid('conversation');
        Route::get('/{conversation}/audio/{message}', 'audio')->whereUuid('conversation')->whereNumber('message');
        Route::delete('/{conversation}', 'destroy')->whereUuid('conversation');
    });

Route::middleware(['auth', 'verified', 'can:mentor-feedback'])
    ->controller(MentorFeedbackController::class)->prefix('accompagnement')->group(function () {
        Route::get('/', 'index')->name('accompagnement.index');
        Route::post('/', 'store');
        Route::delete('/{feedback}', 'destroy')->whereNumber('feedback');
    });

Route::middleware(['auth', 'verified'])->controller(KnowledgeController::class)->prefix('bibliotheque')->group(function () {
    Route::get('/', 'index')->name('bibliotheque.index');
    Route::post('/documents', 'store')->middleware('throttle:20,1');
    Route::get('/documents/{document}', 'show')->whereNumber('document');
    Route::delete('/documents/{document}', 'destroy')->whereNumber('document');
    Route::post('/questions', 'ask')->middleware('throttle:30,1');
    Route::delete('/conversation', 'reset');
});

Route::middleware(['auth', 'verified'])->controller(WorkshopController::class)->prefix('atelier')->group(function () {
    Route::post('/import', 'import');
    Route::post('/{project}/compiler', 'compile')->whereNumber('project')->middleware('throttle:12,1');
    Route::get('/{project}/pdf/{build}', 'pdf')->whereNumber(['project', 'build']);
    Route::post('/{project}/agent', 'agent')->whereNumber('project')->middleware('throttle:30,1');
    Route::delete('/{project}/agent', 'forget')->whereNumber('project');
});

Route::middleware(['auth', 'verified', 'can:admin-feedbacks'])->controller(AdminFeedbackController::class)->group(function () {
    Route::get('/admin/feedbacks', 'index');
    Route::get('/admin/feedbacks/modele.csv', 'template');
    Route::get('/admin/feedbacks/demo/{file}', 'demo');
    Route::get('/admin/feedbacks/imports/{import}', 'index')->whereUuid('import');
    Route::post('/admin/feedbacks/imports', 'preview')->middleware('throttle:10,1');
    Route::post('/admin/feedbacks/imports/{import}/confirmer', 'confirm')->whereUuid('import')->middleware('throttle:10,1');
    Route::post('/admin/feedbacks/{record}/valider', 'approve')->whereNumber('record');
    Route::get('/admin/eef/{file}', 'eef')->where('file', '[^/]+\.pdf');
});

Route::get('/referentiel/eef/{document}/pdf', function (int $document) {
    $row = DB::table('eef_documents')->where('id', $document)->first();
    abort_unless($row && Storage::disk('local')->exists($row->pdf_path), 404);
    $version = request()->query('v');
    $path = $row->pdf_path;
    if ($version !== null) {
        abort_unless(is_string($version) && preg_match('/^[a-f0-9]{64}$/', $version), 404);
        $path = 'eef-originals/'.$version.'.pdf';
        abort_unless(Storage::disk('local')->exists($path), 404);
    }

    return response()->file(Storage::disk('local')->path($path), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
})->whereNumber('document')->middleware(['auth', 'verified']);

Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
});

Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:10,1')->name('google.callback');
Route::get('/auth/google/confirm', [GoogleAuthController::class, 'confirm'])->middleware(['auth', 'throttle:10,1'])->name('google.confirm');

Route::get('/auth/google/link', [GoogleAuthController::class, 'link'])->middleware(['auth', 'verified', 'password.confirm', 'throttle:10,1'])->name('google.link');
