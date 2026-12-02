<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envia mensajes de Teams (Adaptive Card) a traves de un flujo de Power Automate con
 * trigger HTTP. Nunca lanza excepciones: un fallo de Teams no debe romper la operacion.
 */
class TeamsNotifier
{
    public function habilitado()
    {
        return (bool) config('themis.teams.enabled') && config('themis.teams.webhook_url');
    }

    /**
     * @param string $email  Destinatario (email corporativo de Teams)
     * @param string $titulo
     * @param string $texto
     * @param string|null $url        Si se informa, agrega un boton que abre ese link
     * @param string $textoBoton      Texto del boton (solo con $url)
     * @return bool
     */
    public function enviar($email, $titulo, $texto, $url = null, $textoBoton = 'Abrir')
    {
        if (!$this->habilitado() || !$email) {
            return false;
        }

        $card = [
            'type'    => 'AdaptiveCard',
            '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
            'version' => '1.5',
            'body'    => [
                ['type' => 'TextBlock', 'size' => 'Large', 'weight' => 'Bolder', 'wrap' => true, 'text' => $titulo],
                ['type' => 'TextBlock', 'wrap' => true, 'text' => $texto],
            ],
        ];

        if ($url) {
            $card['actions'] = [
                ['type' => 'Action.OpenUrl', 'title' => $textoBoton, 'url' => $url],
            ];
        }

        try {
            $resp = Http::timeout(10)->acceptJson()->post(config('themis.teams.webhook_url'), [
                'recipient' => $email,
                'message'   => $card,
            ]);

            if (!$resp->successful()) {
                Log::error('Teams: respuesta ' . $resp->status() . ' al notificar a ' . $email);
                return false;
            }
            return true;
        } catch (\Exception $e) {
            Log::error('Teams: error notificando a ' . $email . ': ' . $e->getMessage());
            return false;
        }
    }
}
