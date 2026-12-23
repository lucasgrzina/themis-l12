<?php

namespace App\Models;

use Eloquent as Model;

/**
 * Class ClienteTelefono
 * @package App\Models
 *
 * Indice normalizado (solo digitos) de un telefono de un cliente. Derivado de
 * clientes.telefonos; lo reconstruye ClienteObserver y el comando clientes:reindexar-telefonos.
 * Se usa para cruzar numeros de WhatsApp contra clientes de forma indexada.
 *
 * @property integer cliente_id
 * @property string digitos
 * @property string clave
 * @property string raw
 * @property string desc
 */
class ClienteTelefono extends Model
{
    public $table = 'cliente_telefonos';

    public $timestamps = false;

    public $fillable = [
        'cliente_id',
        'digitos',
        'clave',
        'raw',
        'desc',
    ];

    protected $casts = [
        'cliente_id' => 'integer',
    ];

    public function cliente()
    {
        return $this->belongsTo('App\Models\Cliente', 'cliente_id');
    }
}
