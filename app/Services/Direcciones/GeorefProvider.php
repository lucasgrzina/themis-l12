<?php

namespace App\Services\Direcciones;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Proveedor Georef: API oficial del Estado argentino (apis.datos.gob.ar/georef).
 * Gratis, sin API key, sin tarjeta. Normaliza calle + altura a provincia/localidad argentinas.
 *
 * Resuelve todo en una sola llamada (/direcciones), asi que devuelve 'campos' ya armados en cada
 * sugerencia y detalle() no hace falta. Limitacion: Georef no informa codigo postal (queda a mano)
 * y espera calle con altura (numero); sin altura devuelve pocas o ninguna coincidencia.
 */
class GeorefProvider extends AbstractDireccionProvider
{
    public function nombre(): string
    {
        return 'georef';
    }

    public function autocomplete(string $input, ?string $sessionToken = null): array
    {
        try {
            $resp = Http::timeout($this->timeout())
                ->get($this->baseUrl() . '/direcciones', [
                    'direccion' => $input,
                    'max'       => 6,
                    'campos'    => 'estandar',
                ]);

            if (!$resp->successful()) {
                Log::error('Georef direcciones ' . $resp->status() . ' ' . $resp->body());
                return ['ok' => false, 'error' => 'No se pudo consultar el normalizador de direcciones.'];
            }

            $sug = [];
            foreach ($resp->json('direcciones', []) as $i => $d) {
                $calle   = (string) ($d['calle']['nombre'] ?? '');
                $altura  = $d['altura']['valor'] ?? null;
                $loc     = (string) ($d['localidad_censal']['nombre'] ?? ($d['departamento']['nombre'] ?? ''));
                $prov    = (string) ($d['provincia']['nombre'] ?? '');
                $direccion = trim($this->tituloSiMayus($calle) . ($altura ? ' ' . $altura : ''));

                $sug[] = [
                    'id'          => 'georef_' . $i,
                    'descripcion' => (string) ($d['nomenclatura'] ?? $direccion),
                    'campos'      => $this->armarCampos($direccion, $loc, '', $prov),
                ];
            }

            return ['ok' => true, 'sugerencias' => $sug];
        } catch (\Throwable $e) {
            Log::error('Georef direcciones: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo consultar el normalizador de direcciones.'];
        }
    }

    public function detalle(string $id, ?string $sessionToken = null): array
    {
        // Georef ya entrega los campos en la sugerencia; no hay un segundo paso.
        return ['ok' => false, 'error' => 'Georef entrega la direccion en la sugerencia.'];
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('themis.direcciones.georef.base_url', 'https://apis.datos.gob.ar/georef/api'), '/');
    }
}
