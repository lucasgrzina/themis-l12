<?php

namespace App\Services\Google;

use App\Models\Provincia;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente de Google Places (New) para autocompletar direcciones en la ficha de cliente.
 *
 * Dos pasos (una "sesion" de Google, facturada como unidad via sessionToken):
 *  - autocomplete(input, token): sugerencias mientras se tipea.
 *  - detalle(placeId, token): el domicilio elegido, mapeado a los campos de la ficha.
 *
 * Modos (config themis.google_places.mode):
 *  - mock: sin red, sugerencias/detalle de ejemplo (para desarrollar y testear sin API key).
 *  - live: pega contra places.googleapis.com con la API key (server-side; el front no la ve).
 *
 * No lanza excepciones hacia afuera: devuelve ['ok'=>true, ...] o ['ok'=>false,'error'].
 */
class GooglePlacesClient
{
    const AUTOCOMPLETE_URL = 'https://places.googleapis.com/v1/places:autocomplete';
    const DETAILS_URL      = 'https://places.googleapis.com/v1/places/';

    public function habilitado(): bool
    {
        return (bool) config('themis.google_places.enabled');
    }

    public function modo(): string
    {
        return (string) config('themis.google_places.mode', 'mock');
    }

    /**
     * Sugerencias para el texto tipeado.
     * @return array ['ok'=>true,'sugerencias'=>[['place_id','descripcion'], ...]] o ['ok'=>false,'error']
     */
    public function autocomplete(string $input, ?string $sessionToken = null): array
    {
        $input = trim($input);
        if (!$this->habilitado()) {
            return ['ok' => false, 'error' => 'El autocompletado de direcciones está deshabilitado.'];
        }
        if (mb_strlen($input) < 3) {
            return ['ok' => true, 'sugerencias' => []];
        }

        try {
            if ($this->modo() === 'mock') {
                return ['ok' => true, 'sugerencias' => $this->sugerenciasMock($input)];
            }

            $resp = Http::withHeaders([
                'Content-Type'   => 'application/json',
                'X-Goog-Api-Key' => (string) config('themis.google_places.api_key'),
            ])->timeout((int) config('themis.google_places.timeout', 10))
              ->post(self::AUTOCOMPLETE_URL, array_filter([
                  'input'              => $input,
                  'sessionToken'       => $sessionToken,
                  'languageCode'       => config('themis.google_places.language'),
                  'regionCode'         => config('themis.google_places.region'),
                  'includedRegionCodes'=> [config('themis.google_places.region')],
              ]));

            if (!$resp->successful()) {
                Log::error('Google Places autocomplete ' . $resp->status() . ' ' . $resp->body());
                return ['ok' => false, 'error' => 'No se pudo consultar Google Places.'];
            }

            $sug = [];
            foreach ($resp->json('suggestions', []) as $s) {
                $pred = $s['placePrediction'] ?? null;
                if ($pred && !empty($pred['placeId'])) {
                    $sug[] = [
                        'place_id'    => $pred['placeId'],
                        'descripcion' => $pred['text']['text'] ?? ($pred['structuredFormat']['mainText']['text'] ?? ''),
                    ];
                }
            }

            return ['ok' => true, 'sugerencias' => $sug];
        } catch (\Throwable $e) {
            Log::error('Google Places autocomplete: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo consultar Google Places.'];
        }
    }

    /**
     * Detalle del lugar elegido, mapeado a los campos de la ficha.
     * @return array ['ok'=>true,'campos'=>[...],'formatted'] o ['ok'=>false,'error']
     */
    public function detalle(string $placeId, ?string $sessionToken = null): array
    {
        if (!$this->habilitado()) {
            return ['ok' => false, 'error' => 'El autocompletado de direcciones está deshabilitado.'];
        }
        if (trim($placeId) === '') {
            return ['ok' => false, 'error' => 'Falta el identificador del lugar.'];
        }

        try {
            $componentes = $this->modo() === 'mock'
                ? $this->detalleMock($placeId)
                : $this->detalleLive($placeId, $sessionToken);

            if ($componentes === null) {
                return ['ok' => false, 'error' => 'No se pudo obtener el detalle de la dirección.'];
            }

            return ['ok' => true] + $this->mapear($componentes);
        } catch (\Throwable $e) {
            Log::error('Google Places details: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo obtener el detalle de la dirección.'];
        }
    }

    /** Consulta Place Details (New). Devuelve ['addressComponents','formattedAddress'] o null. */
    protected function detalleLive(string $placeId, ?string $sessionToken): ?array
    {
        $resp = Http::withHeaders([
            'X-Goog-Api-Key'    => (string) config('themis.google_places.api_key'),
            'X-Goog-FieldMask'  => 'addressComponents,formattedAddress',
        ])->timeout((int) config('themis.google_places.timeout', 10))
          ->get(self::DETAILS_URL . rawurlencode($placeId), array_filter([
              'sessionToken' => $sessionToken,
              'languageCode' => config('themis.google_places.language'),
              'regionCode'   => config('themis.google_places.region'),
          ]));

        if (!$resp->successful()) {
            Log::error('Google Places details ' . $resp->status() . ' ' . $resp->body());
            return null;
        }

        return [
            'addressComponents' => $resp->json('addressComponents', []),
            'formattedAddress'  => $resp->json('formattedAddress', ''),
        ];
    }

    /** Mapea los addressComponents de Google a los campos de la ficha (direccion/localidad/cp/provincia). */
    public function mapear(array $detalle): array
    {
        $comp = $detalle['addressComponents'] ?? [];
        $get = function (array $tipos) use ($comp) {
            foreach ($comp as $c) {
                foreach ($tipos as $t) {
                    if (in_array($t, $c['types'] ?? [], true)) {
                        return $c['longText'] ?? ($c['shortText'] ?? '');
                    }
                }
            }
            return '';
        };

        $calle   = trim($get(['route']) . ' ' . $get(['street_number']));
        $localidad = $get(['locality', 'administrative_area_level_2']);
        $provNom = $get(['administrative_area_level_1']);
        $cp      = $get(['postal_code']);

        $campos = [];
        if ($calle !== '') {
            $campos['direccion'] = $calle;
        }
        if ($localidad !== '') {
            $campos['localidad'] = $localidad;
        }
        if ($cp !== '') {
            $campos['cp'] = $cp;
        }
        if ($provNom !== '') {
            $idProv = $this->mapearProvincia($provNom);
            if ($idProv) {
                $campos['pais_id'] = 6;
                $campos['provincia_id'] = $idProv;
            }
        }

        return [
            'campos'    => $campos,
            'formatted' => $detalle['formattedAddress'] ?? '',
        ];
    }

    /** Sugerencias de ejemplo (modo mock), derivadas del texto tipeado. */
    protected function sugerenciasMock(string $input): array
    {
        $base = $this->limpiarTexto($input);
        return [
            ['place_id' => 'mock_caba', 'descripcion' => $base . ', CABA, Argentina'],
            ['place_id' => 'mock_laplata', 'descripcion' => $base . ', La Plata, Buenos Aires, Argentina'],
            ['place_id' => 'mock_cordoba', 'descripcion' => $base . ', Córdoba, Argentina'],
        ];
    }

    /** Detalle de ejemplo (modo mock) segun el place_id de sugerenciasMock. */
    protected function detalleMock(string $placeId): array
    {
        $mapa = [
            'mock_caba'    => ['route' => 'Av. Corrientes', 'num' => '1234', 'loc' => 'Ciudad Autónoma de Buenos Aires', 'prov' => 'Capital Federal', 'cp' => 'C1043'],
            'mock_laplata' => ['route' => 'Calle 50', 'num' => '123', 'loc' => 'La Plata', 'prov' => 'Buenos Aires', 'cp' => '1900'],
            'mock_cordoba' => ['route' => 'Av. Colón', 'num' => '500', 'loc' => 'Córdoba', 'prov' => 'Córdoba', 'cp' => '5000'],
        ];
        $d = $mapa[$placeId] ?? $mapa['mock_laplata'];

        return [
            'addressComponents' => [
                ['longText' => $d['num'],  'types' => ['street_number']],
                ['longText' => $d['route'],'types' => ['route']],
                ['longText' => $d['loc'],  'types' => ['locality']],
                ['longText' => $d['prov'], 'types' => ['administrative_area_level_1']],
                ['longText' => $d['cp'],   'types' => ['postal_code']],
                ['longText' => 'Argentina','types' => ['country']],
            ],
            'formattedAddress' => $d['route'] . ' ' . $d['num'] . ', ' . $d['loc'] . ', ' . $d['prov'],
        ];
    }

    /** Mapea una provincia por nombre (sin acentos/mayusculas) contra la tabla provincias. */
    protected function mapearProvincia(string $nombre): ?int
    {
        $objetivo = $this->clave($nombre);
        if ($objetivo === '') {
            return null;
        }
        $alias = [
            'ciudadautonomadebuenosaires' => 'capitalfederal',
            'ciudaddebuenosaires'         => 'capitalfederal',
            'caba'                        => 'capitalfederal',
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

    protected function clave(string $s): string
    {
        $s = strtr($s, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n', 'Ü' => 'u',
        ]);

        return preg_replace('/[^a-z0-9]/', '', strtolower($s));
    }

    protected function limpiarTexto(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', $s));
    }
}
