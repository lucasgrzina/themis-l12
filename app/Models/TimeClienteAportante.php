<?php

namespace App\Models;

use Eloquent as Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Class TimeClienteAportante
 * @package App\Models
 *
 * Vinculo "empresa aportante -> cliente destino": las horas del aportante se
 * suman al destino en la liquidacion y el aportante no se liquida por separado.
 *
 * @property integer cliente_destino_id
 * @property integer cliente_aportante_id
 */
class TimeClienteAportante extends Model
{
    use SoftDeletes;

    public $table = 'time_cliente_aportantes';

    protected $dates = ['deleted_at'];

    public $fillable = [
        'cliente_destino_id',
        'cliente_aportante_id',
    ];

    protected $casts = [
        'cliente_destino_id' => 'integer',
        'cliente_aportante_id' => 'integer',
    ];

    public static $rules = [
        'cliente_destino_id' => 'required|integer',
        'cliente_aportante_id' => 'required|integer',
    ];

    public function destino()
    {
        return $this->belongsTo('App\Models\Cliente', 'cliente_destino_id');
    }

    public function aportante()
    {
        return $this->belongsTo('App\Models\Cliente', 'cliente_aportante_id');
    }
}
