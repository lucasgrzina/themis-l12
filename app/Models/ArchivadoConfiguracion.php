<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuracion del archivado automatico de tramites para un area.
 *
 * @property int         $id
 * @property int         $area_id
 * @property bool        $activo
 * @property int         $antiguedad_anios
 * @property array       $estados             ids de estado_tramites a archivar
 * @property int|null    $usuario_sistema_id  null = "Sistema"
 */
class ArchivadoConfiguracion extends Model
{
    public $table = 'archivado_configuraciones';

    protected $fillable = [
        'area_id',
        'activo',
        'antiguedad_anios',
        'estados',
        'usuario_sistema_id',
    ];

    protected $casts = [
        'area_id'            => 'integer',
        'activo'             => 'boolean',
        'antiguedad_anios'   => 'integer',
        'estados'            => 'array',
        'usuario_sistema_id' => 'integer',
    ];

    public function area()
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function usuarios()
    {
        return $this->hasMany(ArchivadoConfiguracionUsuario::class, 'configuracion_id');
    }

    /** Ids de estado como enteros (el JSON puede venir vacio). */
    public function getEstadosIdsAttribute()
    {
        return array_values(array_map('intval', (array) $this->estados));
    }

    /**
     * Configuracion del area; si todavia no existe devuelve una instancia SIN guardar,
     * inactiva y con los valores por defecto (sirve para pintar el formulario).
     */
    public static function paraArea($areaId)
    {
        $cfg = static::with('usuarios.user')->where('area_id', $areaId)->first();
        if ($cfg) {
            return $cfg;
        }

        $cfg = new static([
            'area_id'            => $areaId,
            'activo'             => false,
            'antiguedad_anios'   => (int) config('themis.archivado.antiguedad_anios', 2) ?: 2,
            'estados'            => [],
            'usuario_sistema_id' => null,
        ]);
        $cfg->setRelation('usuarios', collect());

        return $cfg;
    }
}
