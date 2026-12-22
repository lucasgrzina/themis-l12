<?php

namespace App\Http\Controllers;

use App\Models\WaMensaje;
use App\Services\WhatsAppClient;
use Illuminate\Support\Facades\Storage;

/**
 * Proxy de media de WhatsApp. Se accede SOLO por URL firmada (signed:relative, ver routes/web.php):
 * las imagenes/audios se sirven desde un <img>/<audio> sin header Authorization, por eso no puede
 * ir dentro del grupo jwt. Los binarios viven en el disco privado 'local' (storage/app/private/wa),
 * nunca bajo public/. Prioridad: copia local -> documento de la solapa Docs -> descarga de Meta
 * (que se cachea localmente para no re-bajar en cada reproduccion).
 */
class WhatsappMediaController extends Controller
{
    public function show(WaMensaje $mensaje, WhatsAppClient $client)
    {
        $local = 'wa/' . $mensaje->id;
        $disk  = Storage::disk('local');

        $mime   = $mensaje->media_mime ?: 'application/octet-stream';
        $nombre = $mensaje->media_nombre ?: ('whatsapp-' . $mensaje->id);

        // 1) Copia local (salientes y cache de entrantes ya vistas).
        if ($disk->exists($local)) {
            return $this->stream($disk->path($local), $mime, $nombre, $mensaje->tipo);
        }

        // 2) Ya guardado en la solapa Docs del cliente.
        if ($mensaje->documento_cliente_id && $mensaje->documento) {
            $ruta = Storage::disk('uploads')->path('docs/' . $mensaje->documento->nombre_archivo);
            if (is_file($ruta)) {
                return $this->stream($ruta, $mime, $mensaje->documento->nombre_real ?: $nombre, $mensaje->tipo);
            }
        }

        // 3) Descargar de Meta y cachear (el media_id de Meta expira, por eso se guarda).
        if ($mensaje->media_id) {
            $res = $client->descargarMedia($mensaje->media_id);
            if (!empty($res['ok'])) {
                $disk->put($local, $res['contenido']);
                return $this->stream($disk->path($local), $res['mime'] ?: $mime, $nombre, $mensaje->tipo);
            }
        }

        abort(404, 'Media no disponible');
    }

    /** Documentos como attachment (se descargan); imagen/audio/video inline (se muestran/reproducen). */
    protected function stream(string $ruta, string $mime, string $nombre, ?string $tipo)
    {
        $disposition = $tipo === 'document' ? 'attachment' : 'inline';
        return response()->file($ruta, [
            'Content-Type'        => $mime,
            'Content-Disposition' => $disposition . '; filename="' . addslashes($nombre) . '"',
        ]);
    }
}
