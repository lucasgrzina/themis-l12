<?php

namespace App\Services\Direcciones;

use App\Models\Provincia;

/**
 * Base comun a los proveedores de direcciones: mapeo de provincia por nombre contra la tabla
 * provincias de Themis (cada proveedor nombra las provincias distinto, pero todos caen aca),
 * y helpers de normalizacion de texto.
 */
abstract class AbstractDireccionProvider implements DireccionProvider
{
    const PAIS_ARGENTINA = 6;

    protected function timeout(): int
    {
        return (int) config('themis.direcciones.timeout', 15);
    }

    /**
     * Mapea una provincia por nombre (sin acentos/mayusculas) contra la tabla provincias.
     * Contempla los alias con que AFIP, Georef, OSM y Google nombran CABA / Buenos Aires.
     */
    protected function mapearProvincia(string $nombre): ?int
    {
        $objetivo = $this->clave($nombre);
        if ($objetivo === '') {
            return null;
        }
        // Normaliza las variantes de CABA y de la provincia de Buenos Aires a la clave de la tabla.
        $alias = [
            'ciudadautonomadebuenosaires' => 'capitalfederal',
            'ciudaddebuenosaires'         => 'capitalfederal',
            'caba'                        => 'capitalfederal',
            'capitalfederal'              => 'capitalfederal',
            'provinciadebuenosaires'      => 'buenosaires',
        ];
        $objetivo = $alias[$objetivo] ?? $objetivo;

        foreach (Provincia::all(['id', 'nombre']) as $prov) {
            $clave = $this->clave($prov->nombre);
            if ($clave === $objetivo || ($alias[$clave] ?? null) === $objetivo) {
                return (int) $prov->id;
            }
        }

        return null;
    }

    /** Arma el bloque 'campos' de la ficha a partir de valores ya sueltos. */
    protected function armarCampos(string $direccion, string $localidad, string $cp, string $provinciaNombre): array
    {
        $campos = [];
        if (($d = $this->limpiar($direccion)) !== '') {
            $campos['direccion'] = $d;
        }
        if (($l = $this->limpiar($localidad)) !== '') {
            $campos['localidad'] = $l;
        }
        if (($c = preg_replace('/\s+/', '', $cp)) !== '') {
            $campos['cp'] = $c;
        }
        if (trim($provinciaNombre) !== '') {
            $idProv = $this->mapearProvincia($provinciaNombre);
            if ($idProv) {
                $campos['pais_id'] = self::PAIS_ARGENTINA;
                $campos['provincia_id'] = $idProv;
            }
        }

        return $campos;
    }

    /** Clave de comparacion: minusculas, sin acentos, solo letras y numeros. */
    protected function clave(string $s): string
    {
        $s = strtr($s, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n', 'Ü' => 'u',
        ]);

        return preg_replace('/[^a-z0-9]/', '', strtolower($s));
    }

    protected function limpiar(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /** Pasa un texto TODO-MAYUSCULAS (tipico de Georef) a Capitalizado; deja el resto como viene. */
    protected function tituloSiMayus(string $s): string
    {
        $s = $this->limpiar($s);
        if ($s !== '' && $s === mb_strtoupper($s, 'UTF-8')) {
            return mb_convert_case(mb_strtolower($s, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
        }

        return $s;
    }
}
