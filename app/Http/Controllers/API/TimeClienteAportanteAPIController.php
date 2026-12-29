<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\TimeClienteAportante;
use App\Repositories\TimeClienteAportanteRepository;
use Illuminate\Http\Request;
use Response;

/**
 * Class TimeClienteAportanteAPIController
 * @package App\Http\Controllers\API
 *
 * ABM del vinculo "empresa aportante -> cliente destino" usado por la
 * liquidacion. Valida que no haya cadenas ni aportantes duplicados.
 */
class TimeClienteAportanteAPIController extends AppBaseController
{
    /** @var  TimeClienteAportanteRepository */
    private $repository;

    public function __construct(TimeClienteAportanteRepository $repo)
    {
        $this->repository = $repo;
    }

    public function index(Request $request)
    {
        $query = TimeClienteAportante::with('aportante:id,nombre_completo');
        if ($request->filled('cliente_id')) {
            $query->where('cliente_destino_id', $request->get('cliente_id'));
        }
        if ($request->filled('cliente_destino_id')) {
            $query->where('cliente_destino_id', $request->get('cliente_destino_id'));
        }
        $query->orderBy('id');

        $collection = $query->paginate($request->get('per_page', 50));

        return $this->sendResponse($collection->toArray(), trans('api.success'));
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'cliente_destino_id' => 'required|integer|exists:clientes,id',
            'cliente_aportante_id' => 'required|integer|exists:clientes,id|different:cliente_destino_id',
        ], [
            'different' => 'Un cliente no puede aportarse horas a sí mismo.',
        ]);

        $destino = (int) $request->get('cliente_destino_id');
        $aportante = (int) $request->get('cliente_aportante_id');

        if ($error = $this->validarVinculo($destino, $aportante)) {
            return $this->sendError($error, 422);
        }

        $model = $this->repository->create([
            'cliente_destino_id' => $destino,
            'cliente_aportante_id' => $aportante,
        ]);

        return $this->sendResponse($model->toArray(), trans('api.success'));
    }

    public function destroy($id)
    {
        $model = $this->repository->findWithoutFail($id);
        if (empty($model)) {
            return $this->sendError(trans('api.not_found'));
        }
        try {
            $model->delete();
        } catch (\Exception $e) {
            return $this->sendError($e->getMessage(), 500);
        }
        return $this->sendResponse($id, trans('api.success'));
    }

    /**
     * Reglas: el aportante no puede estar ya asignado a un destino; ni el
     * aportante ser destino de otros; ni el destino ser a su vez aportante
     * (sin cadenas de dos niveles).
     *
     * @return string|null mensaje de error, o null si es valido
     */
    private function validarVinculo($destino, $aportante)
    {
        $yaAsignado = TimeClienteAportante::where('cliente_aportante_id', $aportante)->exists();
        if ($yaAsignado) {
            return 'Esa empresa ya está asignada como aportante de un cliente.';
        }

        $aportanteEsDestino = TimeClienteAportante::where('cliente_destino_id', $aportante)->exists();
        if ($aportanteEsDestino) {
            return 'Esa empresa ya recibe horas de otras (es un cliente destino), no puede ser aportante.';
        }

        $destinoEsAportante = TimeClienteAportante::where('cliente_aportante_id', $destino)->exists();
        if ($destinoEsAportante) {
            return 'El cliente destino aporta sus horas a otro cliente; no puede recibir horas.';
        }

        return null;
    }
}
