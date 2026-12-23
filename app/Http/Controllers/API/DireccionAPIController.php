<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Services\Direcciones\DireccionProviderFactory;
use Illuminate\Http\Request;

/**
 * Proxy de autocompletado de direcciones para la ficha de cliente.
 * El proveedor concreto (mock | georef | photon | google) lo decide la config DIRECCIONES_PROVIDER;
 * el front siempre pega contra estos dos endpoints, sin saber cual esta detras ni ver ninguna key.
 */
class DireccionAPIController extends AppBaseController
{
    public function autocomplete(Request $request)
    {
        if (!DireccionProviderFactory::habilitado()) {
            return $this->sendError('El autocompletado de direcciones está deshabilitado.', 422);
        }

        $input = trim((string) $request->input('input', ''));
        if (mb_strlen($input) < 3) {
            return $this->sendResponse(['sugerencias' => [], 'fuente' => config('themis.direcciones.provider', 'mock')], 'OK');
        }

        $provider = DireccionProviderFactory::make();
        $r = $provider->autocomplete($input, $request->input('session_token'));
        if (empty($r['ok'])) {
            return $this->sendError($r['error'] ?? 'No se pudo consultar el autocompletado.', 422);
        }

        return $this->sendResponse([
            'sugerencias' => $r['sugerencias'],
            'fuente'      => $provider->nombre(),
        ], 'OK');
    }

    public function detalle(Request $request)
    {
        if (!DireccionProviderFactory::habilitado()) {
            return $this->sendError('El autocompletado de direcciones está deshabilitado.', 422);
        }

        $id = (string) $request->input('id', $request->input('place_id', ''));
        if (trim($id) === '') {
            return $this->sendError('Falta el identificador del lugar.', 422);
        }

        $provider = DireccionProviderFactory::make();
        $r = $provider->detalle($id, $request->input('session_token'));
        if (empty($r['ok'])) {
            return $this->sendError($r['error'] ?? 'No se pudo obtener la dirección.', 422);
        }

        return $this->sendResponse([
            'campos'    => $r['campos'],
            'formatted' => $r['formatted'] ?? '',
        ], 'OK');
    }
}
