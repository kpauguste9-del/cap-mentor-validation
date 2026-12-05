<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class MentorEngine
{
    /** @param array<string, mixed> $payload */
    public function request(string $endpoint, array $payload): Response
    {
        $token = config('simulation.engine_token');
        abort_unless(is_string($token) && strlen($token) >= 32, 503, 'Le moteur d’IA n’est pas configuré.');

        try {
            $response = Http::withToken($token)
                ->withoutRedirecting()
                ->withOptions(['proxy' => ''])
                ->connectTimeout(3)
                ->timeout(170)
                ->post('http://127.0.0.1:'.config('simulation.engine_port').'/'.$endpoint, $payload);
        } catch (ConnectionException $exception) {
            // cURL signale le dépassement de délai par l'erreur 28.
            abort(503, str_contains($exception->getMessage(), 'cURL error 28')
                ? 'Le moteur d’IA n’a pas répondu à temps. Votre texte est conservé, réessayez.'
                : 'Le moteur d’IA est arrêté. Démarrez-le puis réessayez.');
        }

        if ($endpoint === 'transcribe') {
            abort_if($response->status() === 422, 422, 'Aucune phrase exploitable. Réessayez avec une phrase courte.');
            abort_unless($response->successful(), 503, 'La transcription locale a échoué. Réessayez ou utilisez le clavier.');
        }

        abort_unless($response->successful(), 503, 'Le moteur d’IA n’a pas pu produire de réponse. Réessayez dans un instant.');

        return $response;
    }
}
