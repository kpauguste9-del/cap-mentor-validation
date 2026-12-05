<?php

namespace App\Console\Commands;

use App\Services\Auth\AuthMail;
use Illuminate\Console\Command;

class AuthMailStatus extends Command
{
    protected $signature = 'cap:mail-status';

    protected $description = 'Vérifie la configuration des mails sans envoyer ni afficher de secret';

    public function handle(AuthMail $mail): int
    {
        $state = $mail->status();
        $this->line('Transport : '.$state['driver']);
        if (! $state['ready']) {
            foreach ($state['missing'] as $missing) {
                $this->warn($missing);
            }

return self::FAILURE;
        }
        $this->info('Configuration prête pour un test d’envoi ; la livraison réelle reste à vérifier.');

        return self::SUCCESS;
    }
}
