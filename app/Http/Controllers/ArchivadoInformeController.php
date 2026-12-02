<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Descarga del informe de archivado (Excel). Se accede SOLO por URL firmada con vencimiento
 * (signed:relative, ver routes/web.php): el link llega por Teams y se abre en el navegador sin
 * el JWT del SPA. Quien tenga el link puede descargar hasta que venza.
 */
class ArchivadoInformeController extends Controller
{
    public function descargar(Request $request, string $archivo)
    {
        // Solo nombres generados por el comando (evita path traversal y otros archivos del disco).
        if (! preg_match('/^informe_archivado_[a-z0-9_-]+\.xlsx$/', $archivo)) {
            abort(404);
        }

        $dir  = trim((string) config('themis.archivado.informe_dir'), '/');
        $disk = Storage::disk('local');
        $ruta = "{$dir}/{$archivo}";

        if (! $disk->exists($ruta)) {
            abort(404, 'El informe ya no esta disponible');
        }

        Log::info('[archivado] Descarga de informe por link.', [
            'archivo' => $archivo,
            'ip'      => $request->ip(),
        ]);

        return response()->download($disk->path($ruta), $archivo, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
