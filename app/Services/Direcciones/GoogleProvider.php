<?php

namespace App\Services\Direcciones;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Proveedor Google Places (New). Requiere API key y billing (proyecto Google Cloud con "Places API
 * (New)" habilitada). La key queda server-side; el front nunca la ve.
 *
 * Flujo en dos pasos agrupados por sessionToken (Google factura la sesion como unidad):
 *  - autocomplete(input, token): sugerencias (sin 'campos'; requieren detalle).
 *  - detalle(placeId, token):    domicilio elegido, mapeado a los campos de la ficha.
 */
class GoogleProvider extends AbstractDireccionProvider
{
    const AUTOCOMPLETE_URL = 'https://places.googleapis.com/v1/places:autocomplete';
    const DETAILS_URL      = 'https://places.googleapis.com/v1/places/';

    public function nombre(): string
    {
        return 'google';
    }

    public function autocomplete(string $input, ?string $sessionToken = null): array
    {
        try {
            $resp = Http::withHeaders([
                'Content-Type'   => 'application/json',
                'X-Goog-Api-Key' => $this->apiKey(),
            ])->timeout($this->timeout())
              ->post(self::AUTOCOMPLETE_URL, array_filter([
                  'input'               => $input,
                  'sessionToken'        => $sessionToken,
                  'languageCode'        => $this->language(),
                  'regionCode'          => $this->region(),
                  'includedRegionCodes' => [$this->region()],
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
                        'id'          => $pred['placeId'],
                        'descripcion' => $pred['text']['text'] ?? ($pred['structuredFormat']['mainText']['text'] ?? ''),
                        'campos'      => null,
                    ];
                }
            }

            return ['ok' => true, 'sugerencias' => $sug];
        } catch (\Throwable $e) {
            Log::error('Google Places autocomplete: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo consultar Google Places.'];
        }
    }

    public function detalle(string $id, ?string $sessionToken = null): array
    {
        if (trim($id) === '') {
            return ['ok' => false, 'error' => 'Falta el identificador del lugar.'];
        }

        try {
            $resp = Http::withHeaders([
                'X-Goog-Api-Key'   => $this->apiKey(),
                'X-Goog-FieldMask' => 'addressComponents,formattedAddress',
            ])->timeout($this->timeout())
              ->get(self::DETAILS_URL . rawurlencode($id), array_filter([
                  'sessionToken' => $sessionToken,
                  'languageCode' => $this->language(),
                  'regionCode'   => $this->region(),
              ]));

            if (!$resp->successful()) {
                Log::error('Google Places details ' . $resp->status() . ' ' . $resp->body());
                return ['ok' => false, 'error' => 'No se pudo obtener el detalle de la dirección.'];
            }

            return [
                'ok'        => true,
                'campos'    => $this->mapearComponentes($resp->json('addressComponents', [])),
                'formatted' => (string) $resp->json('formattedAddress', ''),
            ];
        } catch (\Throwable $e) {
            Log::error('Google Places details: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo obtener el detalle de la dirección.'];
        }
    }

    /** Mapea los addressComponents de Google a los campos de la ficha. */
    protected function mapearComponentes(array $comp): array
    {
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

        $direccion = trim($get(['route']) . ' ' . $get(['street_number']));
        $localidad = $get(['locality', 'administrative_area_level_2']);
        $prov      = $get(['administrative_area_level_1']);
        $cp        = $get(['postal_code']);

        return $this->armarCampos($direccion, $localidad, $cp, $prov);
    }

    protected function apiKey(): string
    {
        return (string) config('themis.direcciones.google.api_key');
    }

    protected function language(): ?string
    {
        return config('themis.direcciones.language');
    }

    protected function region(): ?string
    {
        return config('themis.direcciones.region');
    }
}
