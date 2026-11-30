<?php

namespace App\Models;

use Eloquent as Model;
use Illuminate\Support\Facades\URL;

/**
 * Class WaMensaje
 * @package App\Models
 *
 * Bitacora de mensajes de WhatsApp. Inmutable (no usa SoftDeletes).
 *  - direccion: 'in'  = lo manda el cliente
 *               'out' = lo envia Themis via Cloud API
 *               'echo'= lo envia el usuario desde la app WhatsApp Business (smb_message_echoes)
 *
 * @property integer wa_contacto_id
 * @property string wa_message_id
 * @property string direccion
 * @property string tipo
 * @property string cuerpo
 */
class WaMensaje extends Model
{
    public $table = 'wa_mensajes';

    public $fillable = [
        'wa_contacto_id',
        'wa_message_id',
        'direccion',
        'tipo',
        'cuerpo',
        'media_id',
        'media_mime',
        'media_nombre',
        'documento_cliente_id',
        'estado',
        'error',
        'user_id',
        'wa_timestamp',
        'raw',
    ];

    protected $casts = [
        'wa_contacto_id'       => 'integer',
        'documento_cliente_id' => 'integer',
        'user_id'              => 'integer',
        'raw'                  => 'array',
        'wa_timestamp'         => 'datetime',
    ];

    // Se expone al front: URL firmada (sin JWT) para ver/descargar el media por el proxy.
    protected $appends = ['media_url'];

    // Tipos que llevan un archivo adjunto (media).
    public const TIPOS_MEDIA = ['image', 'audio', 'video', 'document', 'sticker'];

    public function esMedia(): bool
    {
        return in_array($this->tipo, self::TIPOS_MEDIA, true)
            && ($this->media_id || $this->documento_cliente_id);
    }

    /**
     * URL temporal firmada (6h, relativa para tolerar el proxy/tunel) hacia el proxy de media.
     * El front la usa directo en <img>/<audio>/<a>, sin header Authorization.
     */
    public function getMediaUrlAttribute(): ?string
    {
        if (!$this->esMedia()) {
            return null;
        }
        return URL::temporarySignedRoute('whatsapp.media', now()->addHours(6), ['mensaje' => $this->id], false);
    }

    public function contacto()
    {
        return $this->belongsTo('App\Models\WaContacto', 'wa_contacto_id');
    }

    // Documento de la solapa Docs del cliente generado a partir de un adjunto/audio de WhatsApp.
    public function documento()
    {
        return $this->belongsTo('App\Models\DocumentoCliente', 'documento_cliente_id');
    }
}
