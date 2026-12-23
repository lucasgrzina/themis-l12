<?php

namespace App\Http\Controllers\API;

use App\Events\WaMensajeRecibido;
use App\Http\Controllers\AppBaseController;
use App\Models\Cliente;
use App\Models\WaContacto;
use App\Models\WaMensaje;
use App\Models\WaTemplate;
use App\Services\WhatsAppClient;
use App\Services\WhatsAppNotifier;
use App\Support\WaPhone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Response;

/**
 * Class WhatsappAPIController
 * @package App\Http\Controllers\API
 *
 * API de la bandeja de WhatsApp (recepcionistas) y de la solapa WhatsApp del cliente.
 * Fase 1: lectura. Fase 2: envio de texto y media (ventana 24h) + guardar adjuntos en la solapa Docs.
 */
class WhatsappAPIController extends AppBaseController
{
    /**
     * Listado de conversaciones para la bandeja.
     * GET whatsapp/conversaciones?filtro=todas|leads|clientes&q=texto&per_page=20
     */
    public function conversaciones(Request $request)
    {
        $q = WaContacto::query()
            ->with('cliente:id,nombre_completo,cuit');

        switch ($request->get('filtro', 'todas')) {
            case 'leads':
                $q->where('archivada', false)->whereNull('cliente_id');
                break;
            case 'clientes':
                $q->where('archivada', false)->whereNotNull('cliente_id');
                break;
            case 'descartados':
                // Leads archivados (descartados); se pueden reactivar.
                $q->where('archivada', true);
                break;
            default: // todas: activas (no archivadas)
                $q->where('archivada', false);
                break;
        }

        $texto = trim((string) $request->get('q', ''));
        if ($texto !== '') {
            $digitos = preg_replace('/\D+/', '', $texto);
            $q->where(function ($w) use ($texto, $digitos) {
                $w->where('profile_name', 'like', "%{$texto}%")
                  ->orWhere('telefono', 'like', "%{$texto}%");
                if ($digitos !== '') {
                    $w->orWhere('wa_id', 'like', "%{$digitos}%");
                }
                $w->orWhereHas('cliente', function ($c) use ($texto) {
                    $c->where('nombre_completo', 'like', "%{$texto}%")
                      ->orWhere('cuit', 'like', "%{$texto}%");
                });
            });
        }

        $pagina = $q->orderByDesc('ultimo_mensaje_at')
            ->paginate($request->get('per_page', 20));

        // Adjunta un preview del ultimo mensaje a cada conversacion.
        $items = $pagina->getCollection()->map(function (WaContacto $c) {
            $ultimo = $c->mensajes()->orderByDesc('id')->first();
            return [
                'id'                => $c->id,
                'wa_id'             => $c->wa_id,
                'telefono'          => $c->telefono,
                'profile_name'      => $c->profile_name,
                'cliente_id'        => $c->cliente_id,
                'cliente'           => $c->cliente ? [
                    'id'              => $c->cliente->id,
                    'nombre_completo' => $c->cliente->nombre_completo,
                    'cuit'            => $c->cliente->cuit,
                ] : null,
                'lead_estado'       => $c->lead_estado,
                'archivada'         => (bool) $c->archivada,
                'no_leidos'         => $c->no_leidos,
                'ventana_abierta'   => $c->ventanaAbierta(),
                'ultimo_mensaje_at' => optional($c->ultimo_mensaje_at)->toIso8601String(),
                'preview'           => $ultimo ? $this->preview($ultimo) : null,
            ];
        });
        $pagina->setCollection($items);

        return $this->sendResponse($pagina->toArray(), trans('api.success'));
    }

    /**
     * Mensajes de una conversacion (mas nuevos primero, paginado).
     * GET whatsapp/conversaciones/{id}/mensajes
     */
    public function mensajes(Request $request, $id)
    {
        $contacto = WaContacto::findOrFail($id);
        $mensajes = $contacto->mensajes()
            ->orderByDesc('id')
            ->paginate($request->get('per_page', 30));

        return $this->sendResponse($mensajes->toArray(), trans('api.success'));
    }

    /**
     * Marca la conversacion como leida (resetea el contador).
     * PUT whatsapp/conversaciones/{id}/leido
     */
    public function marcarLeido($id)
    {
        $contacto = WaContacto::findOrFail($id);
        $contacto->update(['no_leidos' => 0]);

        return $this->sendResponse(['id' => $contacto->id], trans('api.success'));
    }

    /**
     * Conversacion + mensajes de un cliente (para la solapa WhatsApp del cliente).
     * GET whatsapp/cliente/{clienteId}
     */
    public function porCliente(Request $request, $clienteId)
    {
        $contacto = WaContacto::where('cliente_id', $clienteId)
            ->orderByDesc('ultimo_mensaje_at')
            ->first();

        if (!$contacto) {
            return $this->sendResponse(['contacto' => null, 'mensajes' => []], trans('api.success'));
        }

        $mensajes = $contacto->mensajes()
            ->orderByDesc('id')
            ->paginate($request->get('per_page', 30));

        return $this->sendResponse([
            'contacto' => $contacto->toArray(),
            'mensajes' => $mensajes->toArray(),
        ], trans('api.success'));
    }

    /**
     * Total de mensajes sin leer (badge de la bandeja).
     * GET whatsapp/no-leidos
     */
    public function noLeidos()
    {
        $total = WaContacto::where('archivada', false)->sum('no_leidos');

        return $this->sendResponse((int) $total, trans('api.success'));
    }

    /**
     * Envia un mensaje de texto libre (solo valido dentro de la ventana de 24h).
     * POST whatsapp/conversaciones/{id}/enviar  body: { texto }
     */
    public function enviar(Request $request, $id)
    {
        $contacto = WaContacto::findOrFail($id);

        $texto = trim((string) $request->get('texto', ''));
        if ($texto === '') {
            return $this->sendError('El mensaje está vacío.', 422);
        }
        if (!$contacto->ventanaAbierta()) {
            return $this->sendError('La ventana de 24h está cerrada. Para escribir fuera de la ventana se necesita una plantilla aprobada (próxima etapa).', 422);
        }

        $res = app(WhatsAppClient::class)->enviarTexto($contacto->wa_id, $texto);
        if (empty($res['ok'])) {
            return $this->sendError('No se pudo enviar el mensaje: ' . ($res['error'] ?? 'error de WhatsApp'), 502);
        }

        $mensaje = $this->registrarSaliente($contacto, [
            'wa_message_id' => $res['wamid'] ?? null,
            'tipo'          => 'text',
            'cuerpo'        => $texto,
        ], $request->user());

        return $this->sendResponse($mensaje->toArray(), trans('api.success'));
    }

    /**
     * Envia un adjunto (imagen, audio, video o documento) dentro de la ventana de 24h.
     * POST whatsapp/conversaciones/{id}/enviar-media  (multipart: archivo, caption?)
     */
    public function enviarMedia(Request $request, $id)
    {
        $contacto = WaContacto::findOrFail($id);

        if (!$contacto->ventanaAbierta()) {
            return $this->sendError('La ventana de 24h está cerrada. Para enviar fuera de la ventana se necesita una plantilla aprobada (próxima etapa).', 422);
        }

        $archivo = $request->file('archivo');
        if (!$archivo || !$archivo->isValid()) {
            return $this->sendError('El adjunto no es válido.', 422);
        }

        $mime           = $archivo->getMimeType() ?: ($archivo->getClientMimeType() ?: 'application/octet-stream');
        $nombreOriginal = $archivo->getClientOriginalName() ?: ('adjunto-' . time());
        $caption        = trim((string) $request->get('caption', ''));
        $tipo           = WhatsAppClient::tipoPorMime($mime);
        $client         = app(WhatsAppClient::class);

        $sub = $client->subirMedia($archivo->getRealPath(), $mime, $nombreOriginal);
        if (empty($sub['ok'])) {
            return $this->sendError('No se pudo subir el adjunto a WhatsApp: ' . ($sub['error'] ?? 'error'), 502);
        }

        $env = $client->enviarMedia(
            $contacto->wa_id,
            $tipo,
            $sub['media_id'],
            $caption,
            $tipo === 'document' ? $nombreOriginal : null
        );
        if (empty($env['ok'])) {
            return $this->sendError('No se pudo enviar el adjunto: ' . ($env['error'] ?? 'error'), 502);
        }

        $mensaje = $this->registrarSaliente($contacto, [
            'wa_message_id' => $env['wamid'] ?? null,
            'tipo'          => $tipo,
            'cuerpo'        => $caption !== '' ? $caption : null,
            'media_id'      => $sub['media_id'],
            'media_mime'    => $mime,
            'media_nombre'  => $nombreOriginal,
        ], $request->user());

        // Copia local en el disco privado para el proxy (el media_id de Meta expira).
        try {
            Storage::disk('local')->put('wa/' . $mensaje->id, file_get_contents($archivo->getRealPath()));
        } catch (\Exception $e) {
            Log::warning('WhatsApp: no se pudo guardar copia local del media saliente: ' . $e->getMessage());
        }

        return $this->sendResponse($mensaje->fresh()->toArray(), trans('api.success'));
    }

    /**
     * Plantillas aprobadas disponibles para enviar (selector del front).
     * GET whatsapp/templates
     */
    public function templates()
    {
        $items = WaTemplate::aprobadas()->orderBy('meta_name')->get()->map(function (WaTemplate $t) {
            return [
                'id'        => $t->id,
                'meta_name' => $t->meta_name,
                'idioma'    => $t->idioma,
                'categoria' => $t->categoria,
                'cuerpo'    => $t->cuerpo,
                'variables' => $t->placeholdersCuerpo(),
            ];
        })->all();

        return $this->sendResponse($items, trans('api.success'));
    }

    /**
     * Envia una plantilla aprobada (valido tambien fuera de la ventana de 24h).
     * POST whatsapp/conversaciones/{id}/enviar-template  body: { template_id, variables: {placeholder: texto} }
     */
    public function enviarTemplate(Request $request, $id)
    {
        $contacto = WaContacto::findOrFail($id);

        $tpl = WaTemplate::aprobadas()->find((int) $request->get('template_id'));
        if (!$tpl) {
            return $this->sendError('La plantilla no existe o no está aprobada.', 422);
        }

        $valores = (array) $request->get('variables', []);
        foreach ($tpl->placeholdersCuerpo() as $p) {
            if (!isset($valores[$p]) || trim((string) $valores[$p]) === '') {
                return $this->sendError('Completá todas las variables de la plantilla.', 422);
            }
        }

        $componentes = $tpl->componentesEnvio($valores);
        $res = app(WhatsAppClient::class)->enviarTemplate($contacto->wa_id, $tpl->meta_name, $tpl->idioma, $componentes);
        if (empty($res['ok'])) {
            return $this->sendError('No se pudo enviar la plantilla: ' . ($res['error'] ?? 'error de WhatsApp'), 502);
        }

        $mensaje = $this->registrarSaliente($contacto, [
            'wa_message_id' => $res['wamid'] ?? null,
            'tipo'          => 'template',
            'cuerpo'        => $tpl->render($valores),
        ], $request->user());

        return $this->sendResponse($mensaje->toArray(), trans('api.success'));
    }

    /**
     * Administracion de plantillas (todas, no solo aprobadas) + catalogo de eventos.
     * GET whatsapp/templates/admin
     */
    public function templatesAdmin()
    {
        $items = WaTemplate::orderBy('meta_name')->get()->map(function (WaTemplate $t) {
            return [
                'id'        => $t->id,
                'meta_name' => $t->meta_name,
                'idioma'    => $t->idioma,
                'categoria' => $t->categoria,
                'estado'    => $t->estado,
                'cuerpo'    => $t->cuerpo,
                'variables' => $t->placeholdersCuerpo(),
                'evento'    => $t->evento,
                'activo'    => (bool) $t->activo,
            ];
        })->all();

        return $this->sendResponse([
            'templates' => $items,
            'eventos'   => WaTemplate::eventosDisponibles(),
        ], trans('api.success'));
    }

    /**
     * Actualiza el mapeo a evento y el estado activo de una plantilla.
     * PUT whatsapp/templates/{id}  body: { evento, activo }
     */
    public function actualizarTemplate(Request $request, $id)
    {
        $tpl = WaTemplate::findOrFail($id);

        $evento = $request->get('evento');
        $evento = $evento === '' ? null : $evento;
        if ($evento !== null && !array_key_exists($evento, WaTemplate::eventosDisponibles())) {
            return $this->sendError('El evento seleccionado no es válido.', 422);
        }

        // Un evento solo puede estar mapeado a una plantilla: se libera de las demas.
        if ($evento !== null) {
            WaTemplate::where('evento', $evento)->where('id', '!=', $tpl->id)->update(['evento' => null]);
        }

        $tpl->evento = $evento;
        if ($request->has('activo')) {
            $tpl->activo = (bool) $request->get('activo');
        }
        $tpl->save();

        return $this->sendResponse($tpl->toArray(), trans('api.success'));
    }

    /**
     * Catalogo de eventos de Themis con la plantilla aprobada mapeada a cada uno (si existe).
     * Pensado para que la UI sepa, por evento, que plantilla se usara y que variables pedir.
     * GET whatsapp/eventos
     */
    public function eventos()
    {
        $items = [];
        foreach (WaTemplate::eventosDisponibles() as $key => $label) {
            $tpl = WaTemplate::aprobadas()->porEvento($key)->first();
            $items[] = [
                'evento'   => $key,
                'label'    => $label,
                'template' => $tpl ? [
                    'id'        => $tpl->id,
                    'meta_name' => $tpl->meta_name,
                    'idioma'    => $tpl->idioma,
                    'cuerpo'    => $tpl->cuerpo,
                    'variables' => $tpl->placeholdersCuerpo(),
                ] : null,
            ];
        }

        return $this->sendResponse($items, trans('api.success'));
    }

    /**
     * Aviso manual a un cliente usando la plantilla MAPEADA a un evento de Themis
     * (motor WhatsAppNotifier::avisarPorEvento). Se dispara a mano: NO engancha
     * automaticamente los eventos del dominio. Funciona aunque el cliente no tenga
     * conversacion (la plantilla abre la ventana de 24h).
     * POST whatsapp/clientes/{clienteId}/avisar-evento  body: { evento, variables: {placeholder: texto} }
     */
    public function avisarClientePorEvento(Request $request, $clienteId)
    {
        $cliente = Cliente::find($clienteId);
        if (!$cliente) {
            return $this->sendError('El cliente no existe.', 404);
        }

        $evento = $request->get('evento');
        if (!$evento || !array_key_exists($evento, WaTemplate::eventosDisponibles())) {
            return $this->sendError('El evento seleccionado no es válido.', 422);
        }

        $valores = (array) $request->get('variables', []);
        $res = app(WhatsAppNotifier::class)->avisarPorEvento($cliente, $evento, $valores, $request->user());
        if (empty($res['ok'])) {
            return $this->sendError('No se pudo enviar el aviso: ' . ($res['error'] ?? 'error'), 502);
        }

        $mensaje = WaMensaje::find($res['mensaje_id']);
        return $this->sendResponse($mensaje ? $mensaje->toArray() : $res, trans('api.success'));
    }

    /**
     * Dispara la sincronizacion de plantillas desde Meta (equivale a `php artisan whatsapp:sync-templates`).
     * POST whatsapp/templates/sync
     */
    public function sincronizarTemplates()
    {
        try {
            $code = Artisan::call('whatsapp:sync-templates');
            $salida = trim(Artisan::output());
            if ($code !== 0) {
                return $this->sendError('No se pudieron sincronizar las plantillas. ' . $salida, 502);
            }
            return $this->sendResponse(['salida' => $salida], trans('api.success'));
        } catch (\Exception $e) {
            Log::error('WhatsApp: fallo sincronizando plantillas: ' . $e->getMessage());
            return $this->sendError('Error al sincronizar las plantillas: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Aviso manual a un cliente por plantilla (motor WhatsAppNotifier). Funciona aunque el cliente
     * no tenga conversacion: se inicia con la plantilla usando el telefono de su ficha.
     * POST whatsapp/clientes/{clienteId}/avisar  body: { template_id, variables }
     */
    public function avisarCliente(Request $request, $clienteId)
    {
        $cliente = Cliente::find($clienteId);
        if (!$cliente) {
            return $this->sendError('El cliente no existe.', 404);
        }

        $tpl = WaTemplate::aprobadas()->find((int) $request->get('template_id'));
        if (!$tpl) {
            return $this->sendError('La plantilla no existe o no está aprobada.', 422);
        }

        $valores = (array) $request->get('variables', []);
        $res = app(WhatsAppNotifier::class)->avisar($cliente, $tpl, $valores, $request->user());
        if (empty($res['ok'])) {
            return $this->sendError('No se pudo enviar el aviso: ' . ($res['error'] ?? 'error'), 502);
        }

        $mensaje = WaMensaje::find($res['mensaje_id']);
        return $this->sendResponse($mensaje ? $mensaje->toArray() : $res, trans('api.success'));
    }

    /**
     * Guarda el adjunto de un mensaje en la solapa Docs del cliente vinculado.
     * POST whatsapp/mensajes/{id}/guardar-doc
     */
    public function guardarEnDocs(Request $request, $id)
    {
        $mensaje = WaMensaje::with('contacto.cliente')->findOrFail($id);

        if (!in_array($mensaje->tipo, WaMensaje::TIPOS_MEDIA, true)) {
            return $this->sendError('El mensaje no tiene un adjunto para guardar.', 422);
        }
        if ($mensaje->documento_cliente_id) {
            // Idempotente: ya estaba guardado.
            return $this->sendResponse($mensaje->toArray(), trans('api.success'));
        }
        $contacto = $mensaje->contacto;
        if (!$contacto || !$contacto->cliente_id || !$contacto->cliente) {
            return $this->sendError('La conversación no está vinculada a un cliente. Vinculá un cliente para guardar el adjunto en Docs.', 422);
        }

        // Obtiene el binario: copia local o descarga de Meta (cacheandola).
        $disk  = Storage::disk('local');
        $local = 'wa/' . $mensaje->id;
        $mime  = $mensaje->media_mime;

        if ($disk->exists($local)) {
            $contenido = $disk->get($local);
        } elseif ($mensaje->media_id) {
            $res = app(WhatsAppClient::class)->descargarMedia($mensaje->media_id);
            if (empty($res['ok'])) {
                return $this->sendError('No se pudo descargar el adjunto de WhatsApp (puede haber expirado).', 502);
            }
            $contenido = $res['contenido'];
            $mime      = $res['mime'] ?: $mime;
            $disk->put($local, $contenido);
        } else {
            return $this->sendError('El adjunto ya no está disponible.', 422);
        }

        $ext  = $this->extensionPorMime($mime, $mensaje->media_nombre);
        $base = $mensaje->media_nombre
            ? pathinfo($mensaje->media_nombre, PATHINFO_FILENAME)
            : $this->rotuloMedia($mensaje->tipo) . ' ' . now()->format('Y-m-d H-i');

        $nombreReal    = $base . ($ext ? '.' . $ext : '');
        $slug          = Str::slug($base) ?: 'whatsapp';
        $nombreArchivo = time() . '-wa' . $mensaje->id . '-' . $slug . ($ext ? '.' . $ext : '');

        // Deja el binario en uploads/tmp; DocumentoClienteObserver lo mueve a uploads/docs al crear.
        Storage::disk('uploads')->put('tmp/' . $nombreArchivo, $contenido);

        $doc = $contacto->cliente->documentos()->create([
            'nombre'         => Str::limit($nombreReal, 190, ''),
            'descripcion'    => 'Adjunto recibido por WhatsApp',
            'nombre_archivo' => $nombreArchivo,
            'nombre_real'    => $nombreReal,
            'fecha_archivo'  => now()->format('d/m/Y'),
        ]);

        $mensaje->documento_cliente_id = $doc->id;
        $mensaje->save();

        return $this->sendResponse([
            'mensaje'   => $mensaje->toArray(),
            'documento' => $doc->toArray(),
        ], trans('api.success'));
    }

    /**
     * Busca clientes para vincular un lead (autocomplete por nombre, CUIT o telefono).
     * GET whatsapp/clientes/buscar?q=texto
     */
    public function buscarClientes(Request $request)
    {
        $texto = trim((string) $request->get('q', ''));
        if (mb_strlen($texto) < 2) {
            return $this->sendResponse([], trans('api.success'));
        }
        $digitos = preg_replace('/\D+/', '', $texto);

        $clientes = Cliente::query()
            ->where(function ($w) use ($texto, $digitos) {
                $w->where('nombre_completo', 'like', "%{$texto}%")
                  ->orWhere('cuit', 'like', "%{$texto}%");
                if (strlen($digitos) >= 4) {
                    $w->orWhereHas('telefonosNormalizados', function ($q) use ($digitos) {
                        $q->where('digitos', 'like', "%{$digitos}%");
                    });
                }
            })
            ->orderBy('nombre_completo')
            ->limit(15)
            ->get(['id', 'nombre_completo', 'cuit', 'telefonos']);

        return $this->sendResponse($this->mapClientes($clientes), trans('api.success'));
    }

    /**
     * Sugiere clientes cuyo telefono se parece al del lead (ultimos 10 digitos del wa_id).
     * GET whatsapp/conversaciones/{id}/candidatos
     */
    public function candidatos($id)
    {
        $contacto = WaContacto::findOrFail($id);
        $clave = WaPhone::claveComparacion($contacto->wa_id);
        if (strlen($clave) < 8) {
            return $this->sendResponse([], trans('api.success'));
        }

        $clientes = Cliente::query()
            ->whereHas('telefonosNormalizados', function ($q) use ($clave) {
                $q->where('clave', $clave);
            })
            ->orderBy('nombre_completo')
            ->limit(10)
            ->get(['id', 'nombre_completo', 'cuit', 'telefonos']);

        return $this->sendResponse($this->mapClientes($clientes), trans('api.success'));
    }

    /**
     * Vincula la conversacion (lead) a un cliente existente.
     * POST whatsapp/conversaciones/{id}/vincular  body: { cliente_id }
     */
    public function vincular(Request $request, $id)
    {
        $contacto = WaContacto::findOrFail($id);
        $clienteId = (int) $request->get('cliente_id');
        $cliente = Cliente::find($clienteId);
        if (!$cliente) {
            return $this->sendError('El cliente seleccionado no existe.', 404);
        }

        $contacto->cliente_id  = $cliente->id;
        $contacto->lead_estado = 'convertido';
        $contacto->archivada   = false;
        $contacto->save();

        $this->agregarTelefonoACliente($cliente, $contacto->wa_id);

        return $this->sendResponse(
            $contacto->load('cliente:id,nombre_completo,cuit')->toArray(),
            trans('api.success')
        );
    }

    /**
     * Desvincula la conversacion de su cliente (vuelve a ser lead).
     * POST whatsapp/conversaciones/{id}/desvincular
     */
    public function desvincular($id)
    {
        $contacto = WaContacto::findOrFail($id);
        $contacto->update([
            'cliente_id'  => null,
            'lead_estado' => 'nuevo',
        ]);

        return $this->sendResponse($contacto->toArray(), trans('api.success'));
    }

    /**
     * Descarta un lead: lo marca y lo archiva (sale de la bandeja, recuperable).
     * POST whatsapp/conversaciones/{id}/descartar
     */
    public function descartar($id)
    {
        $contacto = WaContacto::findOrFail($id);
        $contacto->update([
            'lead_estado' => 'descartado',
            'archivada'   => true,
        ]);

        return $this->sendResponse($contacto->toArray(), trans('api.success'));
    }

    /**
     * Reactiva un lead descartado (vuelve a la bandeja).
     * POST whatsapp/conversaciones/{id}/reactivar
     */
    public function reactivar($id)
    {
        $contacto = WaContacto::findOrFail($id);
        $contacto->update([
            'archivada'   => false,
            'lead_estado' => $contacto->cliente_id ? 'convertido' : 'nuevo',
        ]);

        return $this->sendResponse($contacto->toArray(), trans('api.success'));
    }

    /** Proyeccion liviana de clientes para los selectores de vinculacion. */
    protected function mapClientes($clientes): array
    {
        return $clientes->map(function (Cliente $c) {
            $tels = collect((array) $c->telefonos)
                ->pluck('val')
                ->filter()
                ->take(3)
                ->implode(', ');
            return [
                'id'              => $c->id,
                'nombre_completo' => $c->nombre_completo,
                'cuit'            => $c->cuit,
                'telefonos'       => $tels,
            ];
        })->all();
    }

    /**
     * Agrega el numero de WhatsApp a la ficha del cliente (telefonos[]) si todavia no lo tiene,
     * para que el match automatico lo reconozca en el futuro. Compara por los ultimos 10 digitos.
     */
    protected function agregarTelefonoACliente(Cliente $cliente, ?string $waId): void
    {
        $clave = WaPhone::claveComparacion($waId);
        if (strlen($clave) < 8) {
            return;
        }

        $telefonos = array_values(array_filter((array) $cliente->telefonos, function ($t) {
            return is_array($t) && !empty($t['val']);
        }));

        foreach ($telefonos as $t) {
            if (strpos(preg_replace('/\D+/', '', (string) $t['val']), $clave) !== false) {
                return; // ya lo tiene
            }
        }

        $telefonos[] = ['val' => WaPhone::e164($waId), 'tipo' => 'WhatsApp'];
        $cliente->telefonos = $telefonos;
        $cliente->save();
    }

    /** Crea el registro del mensaje saliente, actualiza la conversacion y lo emite por Reverb. */
    protected function registrarSaliente(WaContacto $contacto, array $attrs, $user): WaMensaje
    {
        $mensaje = WaMensaje::create(array_merge([
            'wa_contacto_id' => $contacto->id,
            'direccion'      => 'out',
            'estado'         => 'sent',
            'user_id'        => $user ? $user->id : null,
            'wa_timestamp'   => now(),
        ], $attrs));

        $contacto->update(['ultimo_mensaje_at' => now()]);

        try {
            broadcast(new WaMensajeRecibido($mensaje->load('contacto')));
        } catch (\Exception $e) {
            Log::warning('WhatsApp: no se pudo emitir el broadcast del saliente: ' . $e->getMessage());
        }

        return $mensaje;
    }

    /** Extension de archivo a partir del MIME (con fallback al nombre original). */
    protected function extensionPorMime(?string $mime, ?string $nombre): string
    {
        $mapa = [
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
            'image/gif'       => 'gif',
            'audio/ogg'       => 'ogg',
            'audio/mpeg'      => 'mp3',
            'audio/mp4'       => 'm4a',
            'audio/amr'       => 'amr',
            'video/mp4'       => 'mp4',
            'video/3gpp'      => '3gp',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        ];
        if ($mime && isset($mapa[$mime])) {
            return $mapa[$mime];
        }
        $ext = $nombre ? strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) : '';
        return $ext;
    }

    /** Rotulo legible para un adjunto sin nombre (audios, imagenes sueltas, etc.). */
    protected function rotuloMedia(?string $tipo): string
    {
        $r = [
            'image'    => 'Imagen WhatsApp',
            'audio'    => 'Audio WhatsApp',
            'video'    => 'Video WhatsApp',
            'document' => 'Documento WhatsApp',
            'sticker'  => 'Sticker WhatsApp',
        ];
        return $r[$tipo] ?? 'Adjunto WhatsApp';
    }

    /** Texto corto para el listado segun el tipo de mensaje. */
    protected function preview(WaMensaje $m)
    {
        if ($m->tipo === 'text' || $m->cuerpo) {
            return mb_strimwidth((string) $m->cuerpo, 0, 80, '…');
        }
        $labels = [
            'image'    => '📷 Imagen',
            'audio'    => '🎧 Audio',
            'video'    => '🎞️ Video',
            'document' => '📄 Documento',
            'sticker'  => 'Sticker',
            'location' => '📍 Ubicación',
        ];
        return $labels[$m->tipo] ?? ucfirst($m->tipo);
    }
}
