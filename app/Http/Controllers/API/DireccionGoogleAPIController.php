<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Services\Google\GooglePlacesClient;
use Illuminate\Http\Request;

/**
 * Proxy de Google Places (New) para el autocompletado de direcciones en la ficha de cliente.
 * El front nunca ve la API key: pega contra estos endpoints y el server consulta Google.
 */
class DireccionGoogleAPIController extends AppBaseController
{
    public function autocomplete(Request $request, GooglePlacesClient $places)
    {
        $input = (string) $request->input('input', '');
        $token = $request->input('session_token');

        $r = $places->autocomplete($input, $token);
        if (empty($r['ok'])) {
            return $this->sendError($r['error'] ?? 'No se pudo consultar Google Places.', 422);
        }

        return $this->sendResponse([
            'sugerencias' => $r['sugerencias'],
            'fuente'      => $places->modo() === 'mock' ? 'mock' : 'google',
        ], 'OK');
    }

    public function detalle(Request $request, GooglePlacesClient $places)
    {
        $placeId = (string) $request->input('place_id', '');
        $token = $request->input('session_token');

        $r = $places->detalle($placeId, $token);
        if (empty($r['ok'])) {
            return $this->sendError($r['error'] ?? 'No se pudo obtener la dirección.', 422);
        }

        return $this->sendResponse([
            'campos'    => $r['campos'],
            'formatted' => $r['formatted'],
        ], 'OK');
    }
}
