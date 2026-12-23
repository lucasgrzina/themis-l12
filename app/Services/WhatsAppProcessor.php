<?php

namespace App\Services;

use App\Events\WaMensajeRecibido;
use App\Models\WaContacto;
use App\Models\WaMensaje;
use App\Support\WaPhone;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Traduce los eventos del webhook de WhatsApp a los modelos de Themis.
 * Con un unico numero del estudio, contacto y conversacion son 1:1.
 */
class WhatsAppProcessor
{
    /** Procesa un 'value' de un change del webhook. */
    public function procesarValue(array $value, string $field): void
    {
        // wa_id -> nombre de perfil (viene en 'contacts').
        $perfiles = [];
        foreach ($value['contacts'] ?? [] as $c) {
            if (!empty($c['wa_id'])) {
                $perfiles[$c['wa_id']] = $c['profile']['name'] ?? null;
            }
        }

        // Entrantes (el cliente nos escribe).
        foreach ($value['messages'] ?? [] as $m) {
            $this->guardarMensaje($m, 'in', $perfiles);
        }

        // Echoes de la app WhatsApp Business (lo que manda el usuario desde el celular, Coexistence).
        foreach ($value['message_echoes'] ?? [] as $m) {
            $this->guardarMensaje($m, 'echo', $perfiles);
        }

        // Estados de entrega de lo que enviamos por la API.
        foreach ($value['statuses'] ?? [] as $s) {
            $this->actualizarEstado($s);
        }
    }

    protected function guardarMensaje(array $m, string $direccion, array $perfiles): void
    {
        // En 'in' el contacto es 'from'; en 'echo' el otro extremo es 'to' (el 'from' es nuestro numero).
        $waId = $direccion === 'echo' ? ($m['to'] ?? null) : ($m['from'] ?? null);
        if (!$waId) {
            return;
        }

        $contacto = $this->resolverContacto($waId, $perfiles[$waId] ?? null);

        $wamid = $m['id'] ?? null;
        // Idempotencia: el webhook puede reintentar; no duplicar.
        if ($wamid && WaMensaje::where('wa_message_id', $wamid)->exists()) {
            return;
        }

        [$tipo, $cuerpo, $media] = $this->extraerContenido($m);

        $mensaje = WaMensaje::create([
            'wa_contacto_id' => $contacto->id,
            'wa_message_id'  => $wamid,
            'direccion'      => $direccion,
            'tipo'           => $tipo,
            'cuerpo'         => $cuerpo,
            'media_id'       => $media['id'] ?? null,
            'media_mime'     => $media['mime'] ?? null,
            'media_nombre'   => $media['nombre'] ?? null,
            'estado'         => $direccion === 'in' ? 'received' : null,
            'wa_timestamp'   => isset($m['timestamp']) ? Carbon::createFromTimestamp((int) $m['timestamp']) : now(),
            'raw'            => $m,
        ]);

        // Estado de la conversacion.
        $attrs = ['ultimo_mensaje_at' => now()];
        if ($direccion === 'in') {
            // Cada entrante reabre la ventana de 24h de servicio e incrementa no leidos.
            $attrs['ventana_expira_at'] = now()->addDay();
            $attrs['no_leidos'] = $contacto->no_leidos + 1;
        } elseif ($direccion === 'echo') {
            // Respondieron desde el celular: la conversacion queda al dia.
            $attrs['no_leidos'] = 0;
        }
        $contacto->update($attrs);

        $this->emitir($mensaje->load('contacto'));
    }

    protected function resolverContacto(string $waId, ?string $profileName): WaContacto
    {
        $contacto = WaContacto::firstOrNew(['wa_id' => $waId]);
        if (!$contacto->exists) {
            $contacto->telefono    = WaPhone::e164($waId);
            $contacto->lead_estado = 'nuevo';
            // Match automatico con un cliente por telefono.
            $contacto->cliente_id = $this->buscarClientePorTelefono($waId);
            if ($contacto->cliente_id) {
                $contacto->lead_estado = 'convertido';
            }
        }
        if ($profileName && !$contacto->profile_name) {
            $contacto->profile_name = $profileName;
        }
        $contacto->save();
        return $contacto;
    }

    protected function buscarClientePorTelefono(string $waId): ?int
    {
        $clave = WaPhone::claveComparacion($waId);
        if (strlen($clave) < 8) {
            return null;
        }
        // Match indexado contra el indice normalizado cliente_telefonos (ultimos 10 digitos).
        $id = DB::table('cliente_telefonos as ct')
            ->join('clientes as c', 'c.id', '=', 'ct.cliente_id')
            ->whereNull('c.deleted_at')
            ->where('ct.clave', $clave)
            ->orderBy('ct.cliente_id')
            ->value('ct.cliente_id');
        return $id ? (int) $id : null;
    }

    protected function extraerContenido(array $m): array
    {
        $tipo   = $m['type'] ?? 'text';
        $cuerpo = null;
        $media  = [];

        switch ($tipo) {
            case 'text':
                $cuerpo = $m['text']['body'] ?? null;
                break;
            case 'image':
            case 'audio':
            case 'video':
            case 'document':
            case 'sticker':
                $media = [
                    'id'     => $m[$tipo]['id'] ?? null,
                    'mime'   => $m[$tipo]['mime_type'] ?? null,
                    'nombre' => $m[$tipo]['filename'] ?? null,
                ];
                $cuerpo = $m[$tipo]['caption'] ?? null;
                break;
            case 'location':
                $loc    = $m['location'] ?? [];
                $cuerpo = trim(($loc['name'] ?? '') . ' ' . ($loc['address'] ?? ''))
                    ?: (($loc['latitude'] ?? '') . ',' . ($loc['longitude'] ?? ''));
                break;
            case 'button':
                $cuerpo = $m['button']['text'] ?? null;
                break;
            case 'interactive':
                $cuerpo = $m['interactive']['button_reply']['title']
                    ?? $m['interactive']['list_reply']['title'] ?? null;
                break;
        }

        return [$tipo, $cuerpo, $media];
    }

    protected function actualizarEstado(array $s): void
    {
        $wamid  = $s['id'] ?? null;
        $estado = $s['status'] ?? null;
        if (!$wamid || !$estado) {
            return;
        }
        $mensaje = WaMensaje::where('wa_message_id', $wamid)->first();
        if (!$mensaje) {
            return;
        }
        // No pisar un estado posterior con uno anterior.
        $orden  = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 9];
        $actual = $orden[$mensaje->estado] ?? 0;
        $nuevo  = $orden[$estado] ?? 0;
        if ($nuevo >= $actual) {
            $mensaje->estado = $estado;
            if ($estado === 'failed') {
                $mensaje->error = json_encode($s['errors'] ?? []);
            }
            $mensaje->save();
        }
    }

    protected function emitir(WaMensaje $mensaje): void
    {
        try {
            broadcast(new WaMensajeRecibido($mensaje));
        } catch (\Exception $e) {
            // Reverb puede no estar configurado todavia; no debe romper el proceso.
            Log::warning('WhatsApp: no se pudo emitir el broadcast: ' . $e->getMessage());
        }
    }
}
