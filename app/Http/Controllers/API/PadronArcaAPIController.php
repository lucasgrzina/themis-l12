<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Services\Arca\ArcaPadronClient;
use App\Support\Cuit;

/**
 * Autocompletado de la ficha de Cliente desde el padron de ARCA/AFIP.
 * El front llama GET clientes/padron/{cuit} desde el boton "Traer de ARCA" (junto al CUIL/CUIT).
 * Devuelve SOLO datos; el front decide si pisa los campos ya cargados (pregunta antes de pisar).
 */
class PadronArcaAPIController extends AppBaseController
{
    public function consultar($cuit, ArcaPadronClient $padron)
    {
        if (!Cuit::esValido((string) $cuit)) {
            return $this->sendError('El CUIT/CUIL no es válido.', 422);
        }

        $r = $padron->consultar((string) $cuit);
        if (empty($r['ok'])) {
            return $this->sendError($r['error'] ?? 'No se pudo consultar ARCA.', 422);
        }

        return $this->sendResponse([
            'cuit'         => $r['cuit'],
            'personeria'   => $r['personeria'],
            'campos'       => $r['campos'],
            'fuente'       => $r['fuente'],
            'advertencias' => $r['advertencias'],
        ], 'Datos obtenidos de ARCA');
    }
}
