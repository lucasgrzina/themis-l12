<?php

namespace App\Services;

use App\Support\WaPhone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente de la WhatsApp Cloud API (Graph). Centraliza el envio de mensajes y la descarga de
 * media. No lanza excepciones hacia afuera: un fallo de WhatsApp no debe romper la operacion de
 * Themis (mismo criterio que TeamsNotifier). Las credenciales salen de config/themis.php (.env).
 */
class WhatsAppClient
{
    public function habilitado(): bool
    {
        return (bool) config('themis.whatsapp.enabled')
            && config('themis.whatsapp.phone_number_id')
            && config('themis.whatsapp.token');
    }

    protected function baseUrl(): string
    {
        $v = config('themis.whatsapp.api_version', 'v21.0');
        return "https://graph.facebook.com/{$v}";
    }

    protected function phoneId(): ?string
    {
        return config('themis.whatsapp.phone_number_id');
    }

    protected function http()
    {
        return Http::withToken(config('themis.whatsapp.token'))
            ->acceptJson()
            ->timeout(20);
    }

    /** Mensaje de texto libre (solo valido dentro de la ventana de 24h). */
    public function enviarTexto(string $to, string $texto): array
    {
        return $this->enviar([
            'messaging_product' => 'whatsapp',
            'to'                => WaPhone::paraEnvio($to),
            'type'              => 'text',
            'text'              => ['preview_url' => true, 'body' => $texto],
        ]);
    }

    /**
     * Sube un binario a Meta y devuelve su media_id (necesario para enviar media saliente).
     * POST /{phone_number_id}/media (multipart). Devuelve ['ok'=>true,'media_id'] o ['ok'=>false,'error'].
     */
    public function subirMedia(string $rutaArchivo, string $mime, ?string $nombre = null): array
    {
        if (!$this->habilitado()) {
            return ['ok' => false, 'error' => 'WhatsApp deshabilitado o sin credenciales'];
        }
        if (!is_file($rutaArchivo)) {
            return ['ok' => false, 'error' => 'Archivo inexistente'];
        }
        try {
            $resp = Http::withToken(config('themis.whatsapp.token'))
                ->acceptJson()
                ->timeout(60)
                ->attach('file', file_get_contents($rutaArchivo), $nombre ?: basename($rutaArchivo), ['Content-Type' => $mime])
                ->post($this->baseUrl() . '/' . $this->phoneId() . '/media', [
                    'messaging_product' => 'whatsapp',
                    'type'              => $mime,
                ]);
            if (!$resp->successful() || !$resp->json('id')) {
                Log::error('WhatsApp: subida de media fallida ' . $resp->status() . ' ' . $resp->body());
                return ['ok' => false, 'status' => $resp->status(), 'error' => $resp->json('error.message') ?? $resp->body()];
            }
            return ['ok' => true, 'media_id' => $resp->json('id')];
        } catch (\Exception $e) {
            Log::error('WhatsApp: excepcion al subir media: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Envia un media ya subido a Meta (por media_id). $tipo: image|audio|video|document|sticker.
     * El caption solo aplica a image|video|document; el filename solo a document (audio no admite caption).
     */
    public function enviarMedia(string $to, string $tipo, string $mediaId, ?string $caption = null, ?string $filename = null): array
    {
        $media = ['id' => $mediaId];
        if ($caption !== null && $caption !== '' && in_array($tipo, ['image', 'video', 'document'], true)) {
            $media['caption'] = $caption;
        }
        if ($filename && $tipo === 'document') {
            $media['filename'] = $filename;
        }
        return $this->enviar([
            'messaging_product' => 'whatsapp',
            'to'                => WaPhone::paraEnvio($to),
            'type'              => $tipo,
            $tipo               => $media,
        ]);
    }

    /** Deriva el tipo de mensaje de WhatsApp (image|audio|video|document) a partir del MIME. */
    public static function tipoPorMime(?string $mime): string
    {
        $mime = (string) $mime;
        if (strpos($mime, 'image/') === 0) {
            return 'image';
        }
        if (strpos($mime, 'audio/') === 0) {
            return 'audio';
        }
        if (strpos($mime, 'video/') === 0) {
            return 'video';
        }
        return 'document';
    }

    /**
     * Plantilla aprobada (para iniciar conversacion o enviar fuera de la ventana de 24h).
     * $componentes = estructura 'components' de la Cloud API (parametros de body, etc.).
     */
    public function enviarTemplate(string $to, string $template, string $idioma = 'es_AR', array $componentes = []): array
    {
        $tpl = [
            'name'     => $template,
            'language' => ['code' => $idioma],
        ];
        if ($componentes) {
            $tpl['components'] = $componentes;
        }
        return $this->enviar([
            'messaging_product' => 'whatsapp',
            'to'                => WaPhone::paraEnvio($to),
            'type'              => 'template',
            'template'          => $tpl,
        ]);
    }

    /**
     * Lista las plantillas de la WABA (paginado). GET /{waba_id}/message_templates.
     * Devuelve ['ok'=>true,'templates'=>[...]] o ['ok'=>false,'error'].
     */
    public function listarTemplates(): array
    {
        if (!$this->habilitado()) {
            return ['ok' => false, 'error' => 'WhatsApp deshabilitado o sin credenciales'];
        }
        $waba = config('themis.whatsapp.waba_id');
        if (!$waba) {
            return ['ok' => false, 'error' => 'Falta el WABA ID en la configuración'];
        }
        try {
            $templates = [];
            $url = $this->baseUrl() . '/' . $waba . '/message_templates';
            $params = ['limit' => 100, 'fields' => 'name,language,status,category,components'];
            // Pagina siguiendo paging.next (tope de seguridad por si hay muchas).
            for ($i = 0; $i < 20 && $url; $i++) {
                $resp = $this->http()->get($url, $params);
                $params = []; // la URL de 'next' ya incluye los query params
                if (!$resp->successful()) {
                    Log::error('WhatsApp: listado de templates fallido ' . $resp->status() . ' ' . $resp->body());
                    return ['ok' => false, 'status' => $resp->status(), 'error' => $resp->json('error.message') ?? $resp->body()];
                }
                foreach ($resp->json('data', []) as $t) {
                    $templates[] = $t;
                }
                $url = $resp->json('paging.next');
            }
            return ['ok' => true, 'templates' => $templates];
        } catch (\Exception $e) {
            Log::error('WhatsApp: excepcion al listar templates: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** Marca como leidos (doble check azul) a partir del wamid recibido. */
    public function marcarLeido(string $wamid): array
    {
        return $this->enviar([
            'messaging_product' => 'whatsapp',
            'status'            => 'read',
            'message_id'        => $wamid,
        ]);
    }

    /** POST /{phone_number_id}/messages */
    protected function enviar(array $payload): array
    {
        if (!$this->habilitado()) {
            return ['ok' => false, 'error' => 'WhatsApp deshabilitado o sin credenciales'];
        }
        try {
            $resp = $this->http()->post($this->baseUrl() . '/' . $this->phoneId() . '/messages', $payload);
            if (!$resp->successful()) {
                Log::error('WhatsApp: envio fallido ' . $resp->status() . ' ' . $resp->body());
                return ['ok' => false, 'status' => $resp->status(), 'error' => $resp->json('error.message') ?? $resp->body()];
            }
            return ['ok' => true, 'wamid' => $resp->json('messages.0.id'), 'body' => $resp->json()];
        } catch (\Exception $e) {
            Log::error('WhatsApp: excepcion al enviar: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Obtiene la URL temporal del media y baja su binario (ambos pasos requieren el token).
     * Devuelve ['ok'=>true,'contenido','mime'] o ['ok'=>false,'error'].
     */
    public function descargarMedia(string $mediaId): array
    {
        if (!$this->habilitado()) {
            return ['ok' => false, 'error' => 'WhatsApp deshabilitado'];
        }
        try {
            $meta = $this->http()->get($this->baseUrl() . '/' . $mediaId);
            if (!$meta->successful()) {
                return ['ok' => false, 'error' => 'No se pudo obtener el media ' . $mediaId];
            }
            $url  = $meta->json('url');
            $mime = $meta->json('mime_type');
            if (!$url) {
                return ['ok' => false, 'error' => 'Media sin URL'];
            }
            $bin = $this->http()->get($url);
            if (!$bin->successful()) {
                return ['ok' => false, 'error' => 'No se pudo descargar el binario del media'];
            }
            return ['ok' => true, 'contenido' => $bin->body(), 'mime' => $mime];
        } catch (\Exception $e) {
            Log::error('WhatsApp: excepcion al descargar media: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
