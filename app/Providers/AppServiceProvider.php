<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        Event::listen(Verified::class, function ($event) {
            if ($event->user->hasVerifiedEmail() && in_array(strtolower($event->user->email), config('administration.emails', []), true)) {
                $event->user->forceFill(['role' => 'administrateur'])->save();
            }
        });
        VerifyEmail::toMailUsing(function ($user, $url) {
            return (new MailMessage)
                ->subject('Cap Mentor — Validez votre adresse e-mail')
                ->greeting('Bonjour,')
                ->line('Confirmez votre adresse e-mail pour accéder à votre espace Cap Mentor.')
                ->action('Valider mon adresse', $url)
                ->line('Si vous n’avez pas créé ce compte, ignorez ce message.')
                ->salutation('L’équipe Cap Mentor');
        });
        ResetPassword::toMailUsing(function ($user, $token) {
            return (new MailMessage)
                ->subject('Cap Mentor — Réinitialisez votre mot de passe')
                ->greeting('Bonjour,')
                ->line('Vous recevez ce message à la suite d’une demande de réinitialisation du mot de passe de votre compte.')
                ->action('Choisir un nouveau mot de passe', route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]))
                ->line('Ce lien expire dans '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutes.')
                ->line('Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.')
                ->salutation('L’équipe Cap Mentor');
        });
        $pedagogicalLead = fn ($user) => in_array($user->role, ['administrateur', 'pedagogique'], true) && $user->two_factor_secret && $user->two_factor_confirmed_at;
        Gate::define('publish-training', $pedagogicalLead);
        // Les retours sur un professeur restent réservés à l'équipe pédagogique.
        Gate::define('mentor-feedback', $pedagogicalLead);
        Gate::define('admin-feedbacks', fn ($user) => $user->role === 'administrateur' && $user->two_factor_secret && $user->two_factor_confirmed_at);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
