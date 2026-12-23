<?php

namespace App\Services\Direcciones;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Proveedor Photon (Komoot, sobre OpenStreetMap). Gratis, sin API key, sin tarjeta, pensado para
 * typeahead. A diferencia de Georef, suele traer codigo postal y tiene cobertura internacional.
 *
 * Resuelve en una sola llamada, asi que devuelve 'campos' en la sugerencia y no usa detalle().
 * Se sesga a Argentina con un bbox del pais y se filtran los resultados por countrycode=AR.
 */
class PhotonProvider extends AbstractDireccionProvider
{
    // Bounding box aproximado de Argentina (minLon,minLat,maxLon,maxLat).
    const BBOX_AR = '-73.6,-55.1,-53.6,-21.8';

    public function nombre(): string
    {
        return 'photon';
    }

    public function autocomplete(string $input, ?string $sessionToken = null): array
    {
        try {
            $resp = Http::timeout($this->timeout())
                ->get($this->baseUrl() . '/api', [
                    'q'     => $input,
                    'limit' => 6,
                    'bbox'  => self::BBOX_AR,
                ]);

            if (!$resp->successful()) {
                Log::error('Photon ' . $resp->status() . ' ' . $resp->body());
                return ['ok' => false, 'error' => 'No se pudo consultar el autocompletado de direcciones.'];
            }

            $sug = [];
            foreach ($resp->json('features', []) as $i => $f) {
                $p = $f['properties'] ?? [];
                if (strtoupper((string) ($p['countrycode'] ?? '')) !== 'AR') {
                    continue; // solo Argentina
                }

                $calle  = trim((string) ($p['street'] ?? ($p['name'] ?? '')) . ' ' . (string) ($p['housenumber'] ?? ''));
                $loc    = (string) ($p['city'] ?? ($p['locality'] ?? ($p['district'] ?? ($p['county'] ?? ''))));
                $prov   = (string) ($p['state'] ?? '');
                $cp     = (string) ($p['postcode'] ?? '');

                $desc = $calle;
                if ($loc !== '')  { $desc .= ', ' . $loc; }
                if ($prov !== '') { $desc .= ', ' . $prov; }

                $sug[] = [
                    'id'          => 'photon_' . $i,
                    'descripcion' => $this->limpiar($desc !== '' ? $desc : (string) ($p['name'] ?? $input)),
                    'campos'      => $this->armarCampos($calle, $loc, $cp, $prov),
                ];
            }

            return ['ok' => true, 'sugerencias' => $sug];
        } catch (\Throwable $e) {
            Log::error('Photon: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo consultar el autocompletado de direcciones.'];
        }
    }

    public function detalle(string $id, ?string $sessionToken = null): array
    {
        // Photon ya entrega los campos en la sugerencia; no hay un segundo paso.
        return ['ok' => false, 'error' => 'Photon entrega la direccion en la sugerencia.'];
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('themis.direcciones.photon.base_url', 'https://photon.komoot.io'), '/');
    }
}
