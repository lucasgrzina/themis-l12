<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Jobs\ProcesarWebhookWhatsapp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook de WhatsApp Cloud API. Fuera del middleware jwt.auth (Meta no envia JWT).
 *  - GET  /api/webhooks/whatsapp : verificacion del webhook (hub.challenge).
 *  - POST /api/webhooks/whatsapp : recepcion de eventos; valida firma, responde 200 y encola.
 */
class WebhookWhatsappController extends Controller
{
    /** Verificacion inicial del webhook (Meta -> GET con hub.verify_token). */
    public function verify(Request $request)
    {
        $mode      = $request->get('hub_mode');
        $token     = $request->get('hub_verify_token');
        $challenge = $request->get('hub_challenge');

        $esperado = (string) config('themis.whatsapp.verify_token');
        if ($mode === 'subscribe' && $esperado !== '' && hash_equals($esperado, (string) $token)) {
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }
        return response('Forbidden', 403);
    }

    /** Recepcion de eventos. */
    public function handle(Request $request)
    {
        if (!$this->firmaValida($request)) {
            Log::warning('WhatsApp: firma de webhook invalida.');
            return response('invalid signature', 401);
        }

        $payload = $request->json()->all();
        if ($payload) {
            ProcesarWebhookWhatsapp::dispatch($payload);
        }

        // Meta exige un 200 rapido; el procesamiento real es async.
        return response()->json(['received' => true]);
    }

    /** Valida X-Hub-Signature-256 con el app secret. Sin secret configurado (sandbox) no bloquea. */
    protected function firmaValida(Request $request): bool
    {
        $secret = config('themis.whatsapp.app_secret');
        if (!$secret) {
            return true; // sandbox / sin secret configurado todavia
        }
        $firma = $request->header('X-Hub-Signature-256');
        if (!$firma) {
            return false;
        }
        $esperado = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);
        return hash_equals($esperado, $firma);
    }
}
