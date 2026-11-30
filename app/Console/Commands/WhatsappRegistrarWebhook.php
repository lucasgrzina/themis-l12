<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Registra (o re-registra) el webhook de WhatsApp Cloud API en Meta apuntando a una URL de callback.
 * Util en desarrollo con un tunel (cloudflared/ngrok) cuya URL cambia en cada arranque.
 *
 * Hace tres cosas por Graph API:
 *   1. GET de verificacion contra el callback (confirma que el tunel llega a Themis).
 *   2. POST /{app-id}/subscriptions  -> registra el callback + campos (messages).
 *   3. POST /{waba-id}/subscribed_apps -> suscribe NUESTRA app al WABA (si no, los eventos no llegan).
 *
 * No imprime tokens ni secretos. Credenciales desde config/themis.php (.env):
 *   WHATSAPP_APP_ID, WHATSAPP_APP_SECRET, WHATSAPP_WABA_ID, WHATSAPP_TOKEN, WHATSAPP_VERIFY_TOKEN.
 */
class WhatsappRegistrarWebhook extends Command
{
    protected $signature = 'whatsapp:webhook
        {callback : URL publica completa del callback, ej https://xxx.trycloudflare.com/api/webhooks/whatsapp}
        {--fields=messages : Campos del webhook a suscribir (coma-separados)}
        {--skip-verify : No hace el GET de verificacion previo contra el callback}
        {--verify-retries=15 : Reintentos del verify mientras el tunel se vuelve accesible (DNS)}
        {--verify-wait=3 : Segundos de espera entre reintentos del verify}';

    protected $description = 'Registra/re-registra el webhook de WhatsApp en Meta con la URL de callback dada';

    public function handle(): int
    {
        $cfg      = config('themis.whatsapp');
        $callback = $this->argument('callback');
        $version  = $cfg['api_version'] ?? 'v21.0';
        $base     = "https://graph.facebook.com/{$version}";

        foreach (['app_id', 'app_secret', 'waba_id', 'token', 'verify_token'] as $k) {
            if (empty($cfg[$k])) {
                $this->error("Falta la credencial de WhatsApp: {$k} (revisá el .env).");
                return self::FAILURE;
            }
        }

        $this->info("Callback: {$callback}");
        $this->line("API {$version}  WABA {$cfg['waba_id']}  App {$cfg['app_id']}");

        // 1) Verificacion por el tunel (opcional). Se reintenta: un tunel recien levantado
        //    (cloudflared) anuncia su URL unos segundos antes de que el DNS sea resoluble.
        if (!$this->option('skip-verify')) {
            $challenge = 'ping' . random_int(10000, 99999);
            $intentos  = (int) $this->option('verify-retries');
            $espera    = (int) $this->option('verify-wait');
            $ok        = false;
            $ultimo    = '';

            for ($i = 1; $i <= $intentos; $i++) {
                try {
                    $v = Http::timeout(20)->get($callback, [
                        'hub.mode'         => 'subscribe',
                        'hub.verify_token' => $cfg['verify_token'],
                        'hub.challenge'    => $challenge,
                    ]);
                    if ($v->successful() && trim($v->body()) === $challenge) {
                        $ok = true;
                        break;
                    }
                    $ultimo = "HTTP {$v->status()}";
                } catch (\Exception $e) {
                    $ultimo = $e->getMessage();
                }
                if ($i < $intentos) {
                    $this->line("  esperando que el túnel esté accesible... (intento {$i}/{$intentos})");
                    sleep($espera);
                }
            }

            if (!$ok) {
                $this->error("Verificación fallida tras {$intentos} intentos ({$ultimo}). ¿El túnel apunta a Themis y el verify_token coincide?");
                return self::FAILURE;
            }
            $this->info('✓ Verificación OK (el túnel llega a Themis).');
        }

        // 2) Suscripcion a nivel app (callback + fields).
        $appToken = $cfg['app_id'] . '|' . $cfg['app_secret'];
        $sub = Http::asForm()->post("{$base}/{$cfg['app_id']}/subscriptions", [
            'object'       => 'whatsapp_business_account',
            'callback_url' => $callback,
            'verify_token' => $cfg['verify_token'],
            'fields'       => $this->option('fields'),
            'access_token' => $appToken,
        ]);
        if (!$sub->json('success')) {
            $this->error('subscriptions falló: ' . $sub->body());
            return self::FAILURE;
        }
        $this->info('✓ subscriptions OK');

        // 3) Suscribir nuestra app al WABA.
        $sa = Http::withToken($cfg['token'])->post("{$base}/{$cfg['waba_id']}/subscribed_apps");
        if (!$sa->json('success')) {
            $this->error('subscribed_apps falló: ' . $sa->body());
            return self::FAILURE;
        }
        $this->info('✓ subscribed_apps OK');

        $this->newLine();
        $this->info('Webhook registrado. Los mensajes entrantes ya deberían llegar a la bandeja.');
        return self::SUCCESS;
    }
}
