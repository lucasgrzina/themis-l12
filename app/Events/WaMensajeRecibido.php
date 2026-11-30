<?php

namespace App\Events;

use App\Models\WaMensaje;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Se emite por Reverb cuando entra/cambia un mensaje de WhatsApp.
 *  - La bandeja (recepcionistas) escucha el canal privado 'whatsapp'.
 *  - La solapa WhatsApp del cliente escucha 'whatsapp.cliente.{id}'.
 */
class WaMensajeRecibido implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var WaMensaje */
    public $mensaje;

    public function __construct(WaMensaje $mensaje)
    {
        $this->mensaje = $mensaje;
    }

    public function broadcastOn(): array
    {
        $canales   = [new PrivateChannel('whatsapp')];
        $clienteId = $this->mensaje->contacto->cliente_id ?? null;
        if ($clienteId) {
            $canales[] = new PrivateChannel('whatsapp.cliente.' . $clienteId);
        }
        return $canales;
    }

    public function broadcastAs(): string
    {
        return 'wa.mensaje';
    }

    public function broadcastWith(): array
    {
        $m = $this->mensaje;
        return [
            'id'                   => $m->id,
            'wa_contacto_id'       => $m->wa_contacto_id,
            'cliente_id'           => $m->contacto->cliente_id ?? null,
            'direccion'            => $m->direccion,
            'tipo'                 => $m->tipo,
            'cuerpo'               => $m->cuerpo,
            'estado'               => $m->estado,
            'media_mime'           => $m->media_mime,
            'media_nombre'         => $m->media_nombre,
            'media_url'            => $m->media_url,
            'documento_cliente_id' => $m->documento_cliente_id,
            'wa_timestamp'         => optional($m->wa_timestamp)->toIso8601String(),
            'created_at'           => optional($m->created_at)->toIso8601String(),
        ];
    }
}
