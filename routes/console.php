<?php

use App\Models\AssistantThread;
use App\Models\CoachConversation;
use App\Models\FeedbackImport;
use App\Models\MentorSimulation;
use App\Models\User;
use App\Services\MentorEngine;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('cap:role {email} {role}', function () {
    $role = $this->argument('role');
    if (! in_array($role, ['enseignant', 'pedagogique', 'operationnel', 'administrateur'], true)) {
        $this->error('Rôle inconnu.');

        return 1;
    }
    $user = User::where('email', $this->argument('email'))->firstOrFail();
    $user->role = $role;
    $user->save();
    $this->info('Rôle enregistré.');

    return 0;
})->purpose('Attribuer un rôle Cap Mission à un compte existant');

Artisan::command('cap:purge-simulations', function () {
    MentorSimulation::where('expires_at', '<=', now())->delete();
    CoachConversation::where('expires_at', '<=', now())->delete();
    AssistantThread::where('channel', 'orchestrateur')->where('updated_at', '<=',
        now()->subDays(max(1, (int) config('agents.retention_days'))))->delete();
})->purpose('Supprimer les simulations et échanges avec le coach arrivés à échéance');

Schedule::command('cap:purge-simulations')->hourly();

Artisan::command('cap:agent-status', function () {
    try {
        $state = app(MentorEngine::class)->request('health', [])->json();
        if (! is_array($state) || ($state['status'] ?? null) !== 'ok') {
            $this->error('Le moteur ne renvoie pas un état valide.');

            return 1;
        }
        $this->info('Connexion Laravel → moteur : OK');
        $this->line('Fournisseur : '.($state['backend'] ?? '?').' ; modèle : '.($state['model'] ?? '?'));
        $this->line('Voix : '.(! empty($state['voice']) ? 'active' : 'désactivée (dialogue écrit disponible)'));
        $this->line('Cette vérification ne consomme aucun appel de génération.');

        return 0;
    } catch (HttpExceptionInterface $error) {
        $this->error($error->getMessage());

        return 1;
    }
})->purpose('Vérifier le raccordement Laravel au moteur sans afficher de secret ni appeler le fournisseur');

Schedule::call(function () {
    FeedbackImport::where('status', 'preview')->where('created_at', '<', now()->subDay())
        ->update(['payload' => encrypt('[]', false), 'status' => 'expired']);
})->daily()->name('expire-feedback-previews');
