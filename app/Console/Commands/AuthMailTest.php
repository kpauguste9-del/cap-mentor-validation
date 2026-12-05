<?php

namespace App\Console\Commands;

use App\Services\Auth\AuthMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AuthMailTest extends Command
{
    protected $signature = 'cap:mail-test {email}';

    protected $description = 'Envoie un mail de test sans lien ni code de connexion';

    public function handle(AuthMail $mail): int
    {
        $email = $this->argument('email');
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Adresse de réception invalide.');

            return self::FAILURE;
        }
        if (! $mail->status()['ready']) {
            $this->error('Envoi non configuré. Lancez cap:mail-status.');

            return self::FAILURE;
        }
        try {
            Mail::raw('Bonjour, ce message confirme que Cap Mentor a pu transmettre un mail à votre service de messagerie. Vous pouvez maintenant utiliser les liens de validation et de récupération envoyés par l’application.', fn ($message) => $message->to($email)->subject('Cap Mentor — Test d’envoi'));
        } catch (TransportExceptionInterface) {
            $this->error('Le service a refusé l’envoi. Vérifiez les identifiants, sans les copier dans le journal.');

            return self::FAILURE;
        }
        $this->info('Message accepté par le transport. Vérifiez votre boîte de réception et les indésirables.');

        return self::SUCCESS;
    }
}
