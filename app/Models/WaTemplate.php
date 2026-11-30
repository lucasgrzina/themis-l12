<?php

namespace App\Models;

use Eloquent as Model;

/**
 * Class WaTemplate
 * @package App\Models
 *
 * Plantilla aprobada en Meta + mapeo a eventos/variables de Themis. Se usa para iniciar
 * conversacion o enviar fuera de la ventana de 24h (avisos automaticos de tramites/juicios).
 *
 * @property string meta_name
 * @property string idioma
 * @property string estado
 * @property array variables
 * @property string evento
 */
class WaTemplate extends Model
{
    public $table = 'wa_templates';

    public $fillable = [
        'meta_name',
        'idioma',
        'categoria',
        'estado',
        'cuerpo',
        'variables',
        'evento',
        'activo',
    ];

    protected $casts = [
        'variables' => 'array',
        'activo'    => 'boolean',
    ];

    public function scopeAprobadas($query)
    {
        return $query->where('estado', 'APPROVED')->where('activo', true);
    }
}
