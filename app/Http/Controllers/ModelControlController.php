<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

class ModelControlController extends Controller
{
    public function status(): JsonResponse
    {
        $state = ['active' => false, 'voice' => false, 'model' => null, 'backend' => null,
            'canActivate' => (bool) config('simulation.allow_local_activation')];
        $token = config('simulation.engine_token');
        if (! is_string($token) || strlen($token) < 32) {
            return response()->json($state);
        }
        try {
            $response = Http::withToken($token)->withoutRedirecting()->withOptions(['proxy' => ''])
                ->connectTimeout(1)->timeout(2)
                ->post('http://127.0.0.1:'.config('simulation.engine_port').'/health', []);
            if ($response->successful() && $response->json('status') === 'ok') {
                $state['active'] = true;
                $state['voice'] = $response->json('voice') === true;
                $state['model'] = $response->json('model');
                $state['backend'] = $response->json('backend');
            }
        } catch (ConnectionException) {
            // L’arrêt du moteur est un état normal de cette commande.
        }

        return response()->json($state);
    }

    public function activate(): JsonResponse
    {
        abort_unless(config('simulation.allow_local_activation'), 403, 'Activation indisponible sur ce serveur.');
        // Commande fixe : aucun nom de service, modèle ou argument reçu du navigateur.
        try {
            $result = Process::timeout(5)->run(['systemctl', '--user', 'start', '--no-block', 'cap-mentor-engine.service']);
        } catch (ProcessTimedOutException) {
            abort(503, 'Le moteur ne peut pas démarrer. Consultez le responsable de l’application.');
        }
        abort_unless($result->successful(), 503, 'Le moteur ne peut pas démarrer. Consultez le responsable de l’application.');

        return response()->json(['starting' => true], 202);
    }
}
