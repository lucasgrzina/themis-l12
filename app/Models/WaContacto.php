<?php

namespace App\Models;

use Eloquent as Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Class WaContacto
 * @package App\Models
 *
 * Un numero de WhatsApp (lead o cliente). Llave de vinculacion contra clientes.telefonos.
 * Con un unico numero del estudio, contacto y conversacion son 1:1, por eso el estado de la
 * conversacion (ventana de 24h, no leidos, archivada) vive aca.
 *
 * @property string wa_id
 * @property string telefono
 * @property string profile_name
 * @property integer cliente_id
 * @property string lead_estado
 */
class WaContacto extends Model
{
    use SoftDeletes;

    public $table = 'wa_contactos';

    protected $dates = ['deleted_at'];

    public $fillable = [
        'wa_id',
        'telefono',
        'profile_name',
        'cliente_id',
        'lead_estado',
        'user_id',
        'ventana_expira_at',
        'no_leidos',
        'archivada',
        'ultimo_mensaje_at',
        'notas',
    ];

    protected $casts = [
        'cliente_id'        => 'integer',
        'user_id'           => 'integer',
        'no_leidos'         => 'integer',
        'archivada'         => 'boolean',
        'ventana_expira_at' => 'datetime',
        'ultimo_mensaje_at' => 'datetime',
    ];

    // Se expone al front (solapa del cliente) para habilitar el compositor dentro de la ventana.
    protected $appends = ['ventana_abierta'];

    public function getVentanaAbiertaAttribute(): bool
    {
        return $this->ventanaAbierta();
    }

    public function cliente()
    {
        return $this->belongsTo('App\Models\Cliente', 'cliente_id');
    }

    public function usuario()
    {
        return $this->belongsTo('App\User', 'user_id');
    }

    public function mensajes()
    {
        return $this->hasMany('App\Models\WaMensaje', 'wa_contacto_id');
    }

    // Lead sin vincular a un cliente.
    public function scopeLeads($query)
    {
        return $query->whereNull('cliente_id');
    }

    // La ventana de 24h de servicio sigue abierta (se puede enviar mensaje libre; si no, solo template).
    public function ventanaAbierta()
    {
        return $this->ventana_expira_at && $this->ventana_expira_at->isFuture();
    }
}
