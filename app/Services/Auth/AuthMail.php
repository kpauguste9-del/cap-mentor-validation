<?php

namespace App\Services\Auth;

use Illuminate\Validation\ValidationException;

class AuthMail
{
    public function status(): array
    {
        $driver = (string) config('mail.default');
        $missing = [];
        if ($driver === 'array' && app()->runningUnitTests()) {
            return ['ready' => true, 'driver' => $driver, 'missing' => []];
        }
        $from = (string) config('mail.from.address');
        if (! filter_var($from, FILTER_VALIDATE_EMAIL) || preg_match('/@(example\.(com|org|net)|test)$/i', $from)) {
            $missing[] = 'Adresse expéditeur réelle';
        }
        if ($driver === 'smtp') {
            if (! config('mail.mailers.smtp.url')) {
                $host = (string) config('mail.mailers.smtp.host');
                if (! $host || in_array($host, ['127.0.0.1', 'localhost'], true)) {
                    $missing[] = 'Serveur SMTP externe';
                }
                if (! config('mail.mailers.smtp.username')) {
                    $missing[] = 'Identifiant SMTP';
                }
                if (! config('mail.mailers.smtp.password')) {
                    $missing[] = 'Mot de passe SMTP ou mot de passe d’application';
                }
            }
        } elseif ($driver === 'resend') {
            if (! config('services.resend.key')) {
                $missing[] = 'Clé Resend';
            }
        } elseif ($driver === 'postmark') {
            if (! config('services.postmark.key')) {
                $missing[] = 'Clé Postmark';
            }
        } elseif ($driver === 'ses') {
            if (! config('services.ses.key') || ! config('services.ses.secret')) {
                $missing[] = 'Identifiants SES';
            }
        } else {
            $missing[] = 'Service d’envoi réel (le journal ne livre pas les e-mails)';
        }

        return ['ready' => $missing === [], 'driver' => $driver, 'missing' => $missing];
    }

    public function ensure(): void
    {
        if (! $this->status()['ready']) {
            throw ValidationException::withMessages(['email' => 'L’envoi des e-mails n’est pas encore configuré. Aucun lien de connexion n’a été écrit dans le journal. Contactez le responsable de l’application.']);
        }
    }
}
