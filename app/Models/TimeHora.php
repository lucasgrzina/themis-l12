<?php

namespace App\Models;

use Eloquent as Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Class TimeHora
 * @package App\Models
 * @version November 29, 2018, 5:10 pm -03
 *
 * @property integer user_id
 * @property integer cliente_id
 * @property integer gestion_id
 * @property integer referencia_id
 * @property string referencia
 * @property boolean facturar
 * @property string descripcion
 * @property date fecha
 * @property integer minutos
 */
class TimeHora extends Model
{
    use SoftDeletes;

    public $table = 'time_horas';
    

    protected $dates = ['deleted_at'];


    public $fillable = [
        'user_id',
        'cliente_id',
        'gestion_id',
        'referencia',
        'facturar',
        'tipo_facturacion',
        'descripcion',
        'fecha',
        'minutos',
        'estado',
        'inicio',
        'fin'
    ];

    /**
     * Tipos de facturacion posibles para una hora cargada.
     */
    const TIPO_ABONO = 'abono';
    const TIPO_POR_HORA = 'por_hora';
    const TIPO_NO_FACTURABLE = 'no_facturable';

    public static $tiposFacturacion = [
        self::TIPO_ABONO => 'Facturable por abono/presupuesto',
        self::TIPO_POR_HORA => 'Facturable por hora',
        self::TIPO_NO_FACTURABLE => 'No facturable',
    ];

    /**
     * Etiqueta legible del tipo de facturacion (vacio si no esta clasificada).
     */
    public function getTipoFacturacionLabelAttribute()
    {
        $tipo = $this->attributes['tipo_facturacion'] ?? null;
        return $tipo && isset(self::$tiposFacturacion[$tipo]) ? self::$tiposFacturacion[$tipo] : '';
    }

    /**
     * The attributes that should be casted to native types.
     *
     * @var array
     */
    protected $casts = [
        'user_id' => 'integer',
        'cliente_id' => 'integer',
        'gestion_id' => 'integer',
        'referencia' => 'string',
        'facturar' => 'boolean',
        'tipo_facturacion' => 'string',
        'descripcion' => 'string',
        'fecha' => 'date',
        'minutos' => 'integer',
        'inicio' => 'datetime',
        'fin' => 'datetime'
    ];

    /**
     * Validation rules
     *
     * @var array
     */
    public static $rules = [
        //'user_id' => 'required',
        'cliente_id' => 'required',
        'gestion_id' => 'required',
        //'referencia_id' => 'required_if:referencia,==,null',
        //'fecha' => 'required',
        'minutos' => 'required',
        'tipo_facturacion' => 'required|in:abono,por_hora,no_facturable'
    ];

    public $appends = ['fecha_dp'];

    public function getFechaDpAttribute($value)
    {
        return ($this->attributes['fecha'] ? \Carbon\Carbon::createFromFormat('Y-m-d',\Illuminate\Support\Str::limit($this->attributes['fecha'],10,''))->toIso8601String() : "");
    }

    public function getFechaAttribute($value)
    {
        return ($this->attributes['fecha'] ? \Illuminate\Support\Str::limit($this->attributes['fecha'],10,'') : null);
    }

    public function cliente() 
    {
        return $this->belongsTo('App\Models\Cliente','cliente_id');
    } 

    public function usuario() 
    {
        return $this->belongsTo('App\User','user_id');
    } 
        
    public function gestion() 
    {
        return $this->belongsTo('App\Models\TimeGestion','gestion_id');
    } 
     
}
