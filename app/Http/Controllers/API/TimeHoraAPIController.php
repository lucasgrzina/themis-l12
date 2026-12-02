<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\API\CreateUpdateTimeHoraAPIRequest;
use App\Models\TimeHora;
use App\Repositories\Criteria\CustomDataTableCriteria;
use App\Repositories\Criteria\TimeHorasCriteria;
use App\Repositories\TimeHoraRepository;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Prettus\Repository\Criteria\RequestCriteria;
use Response;

/**
 * Class TimeHoraController
 * @package App\Http\Controllers\API
 */

class TimeHoraAPIController extends AppBaseController
{
    /** @var  TimeHoraRepository */
    private $repository;

    public function __construct(TimeHoraRepository $repo)
    {
        $this->repository = $repo;
    }

    /**
     * Display a listing of the TimeHora.
     * GET|HEAD /timeHoras
     *
     * @param Request $request
     * @return Response
     */
    public function index(Request $request)
    {
        $this->repository->pushCriteria(new TimeHorasCriteria($request));
        //$this->repository->pushCriteria(new CustomDataTableCriteria($request));
        //$this->repository->pushCriteria(new RequestCriteria($request));

        $collection = $this->repository->with([
            'cliente' => function($q) {
                $q->select('nombre_completo','id');
            },
            'usuario' => function($q) {
                $q->select('name','username','id');
            },  
            'gestion' => function($q) {
                $q->select('nombre','id');
            },                                  
        ])->orderBy('fecha','asc')->orderBy('id','asc')->paginate($request->get('per_page',50));

        $data = $collection->toArray();
        // Totalizador de minutos segun los filtros de consulta (todas las paginas).
        $data['total_minutos'] = $this->repository->totalMinutos();

        return $this->sendResponse($data, trans('api.success'));
    }

    /**
     * Store a newly created TimeHora in storage.
     * POST /timeHoras
     *
     * @param CreateTimeHoraAPIRequest $request
     *
     * @return Response
     */
    public function store(CreateUpdateTimeHoraAPIRequest $request)
    {
        $input = $request->except(['gestion','cliente','usuario','estado','inicio','fin','hora_inicio','hora_fin']);

        try
        {
            DB::beginTransaction();
            $input['fecha'] = Carbon::createFromFormat('Y-m-d',\Illuminate\Support\Str::limit($input['fecha_dp'],10,''))->format('Y-m-d');
            // Solo el administrador del Time (nivel 5) puede cargar horas en nombre
            // de otro usuario (ej. el usuario "Director"). El resto carga a su nombre.
            $esAdminTime = (int) request()->user()->time_level === 5;
            $input['user_id'] = ($esAdminTime && $request->filled('user_id'))
                ? (int) $request->get('user_id')
                : request()->user()->id;
            $input['estado'] = 'vinculada';
            // 'facturar' (booleano usado por los informes) se deriva del tipo elegido.
            $input['facturar'] = ($input['tipo_facturacion'] ?? null) === TimeHora::TIPO_NO_FACTURABLE ? 0 : 1;
            $input = array_merge($input, $this->inicioFin($input['fecha'], $request->get('hora_inicio'), $request->get('hora_fin')));
            $model = $this->repository->create($input);
            DB::commit();
            return $this->sendResponse($model->toArray(), trans('api.success'));
        }
        catch(\Exception $e)
        {
            DB::rollback();
            return $this->sendError($e->getMessage());
        }
    }

    /**
     * Display the specified TimeHora.
     * GET|HEAD /timeHoras/{id}
     *
     * @param  int $id
     *
     * @return Response
     */
    public function show($id)
    {
        $model = $this->repository->findWithoutFail($id);

        if (empty($model)) {
            return $this->sendError(trans('api.not_found'));
        }

        return $this->sendResponse($model->toArray(), trans('api.success'));
    }

    /**
     * Update the specified TimeHora in storage.
     * PUT/PATCH /timeHoras/{id}
     *
     * @param  int $id
     * @param UpdateTimeHoraAPIRequest $request
     *
     * @return Response
     */
    public function update($id, CreateUpdateTimeHoraAPIRequest $request)
    {
        $input = $request->except(['gestion','cliente','usuario','estado','inicio','fin','hora_inicio','hora_fin']);

        try
        {
            DB::beginTransaction();        
            $input['fecha'] = Carbon::createFromFormat('Y-m-d',\Illuminate\Support\Str::limit($input['fecha_dp'],10,''))->format('Y-m-d');
            /** @var TimeHora $model */
            $model = $this->repository->findWithoutFail($id);

            if (empty($model)) {
                throw new \Exception(trans('api.not_found'), 1);
            }

            // Solo el administrador del Time (nivel 5) puede modificar horas de otro
            // usuario. El resto solo puede modificar las suyas.
            if ((int) request()->user()->time_level !== 5
                && (int) $model->user_id !== (int) request()->user()->id) {
                throw new \Exception('No está autorizado para modificar horas de otro usuario.', 1);
            }

            $input['estado'] = 'vinculada';
            // 'facturar' (booleano usado por los informes) se deriva del tipo elegido.
            $input['facturar'] = ($input['tipo_facturacion'] ?? null) === TimeHora::TIPO_NO_FACTURABLE ? 0 : 1;
            // Solo el administrador del Time (nivel 5) puede reasignar el autor de la hora.
            if ((int) request()->user()->time_level !== 5) {
                unset($input['user_id']);
            }
            $input = array_merge($input, $this->inicioFin($input['fecha'], $request->get('hora_inicio'), $request->get('hora_fin')));
            $model = $this->repository->update($input, $id);

            DB::commit();
            return $this->sendResponse($model->toArray(), trans('api.success'));
        }
        catch(\Exception $e)
        {
            DB::rollback();
            return $this->sendError($e->getMessage());
        }

    }

    /**
     * Remove the specified TimeHora from storage.
     * DELETE /timeHoras/{id}
     *
     * @param  int $id
     *
     * @return Response
     */
    public function destroy($id)
    {
        /** @var TimeHora $model */
        $model = $this->repository->findWithoutFail($id);

        if (empty($model)) {
            return $this->sendError(trans('api.not_found'));
        }

        // Solo el administrador del Time (nivel 5) puede eliminar horas de otro
        // usuario. El resto solo puede eliminar las suyas.
        if ((int) request()->user()->time_level !== 5
            && (int) $model->user_id !== (int) request()->user()->id) {
            return $this->sendError('No está autorizado para eliminar horas de otro usuario.', 403);
        }

        $model->delete();

        return $this->sendResponse($id, trans('api.success'));
    }

    public function removeSelected(Request $request)
    {
        $ids = $request->get('ids',[]);
        $this->repository->deleteByIds($ids);
        return $this->sendResponse($ids, trans('api.success'));   
    }    

    /**
     * Cambia el tipo de facturacion de una hora desde el listado (solo nivel 5).
     * Mantiene sincronizado el booleano 'facturar' usado por los informes.
     */
    public function facturar(Request $request)
    {
        $this->validate($request, [
            'id' => 'required',
            'tipo_facturacion' => 'required|in:abono,por_hora,no_facturable',
        ]);

        try
        {
            DB::beginTransaction();

            $model = $this->repository->findWithoutFail($request->get('id'));

            if (empty($model)) {
                throw new \Exception(trans('api.not_found'), 1);
            }

            $model->tipo_facturacion = $request->get('tipo_facturacion');
            $model->facturar = $model->tipo_facturacion === TimeHora::TIPO_NO_FACTURABLE ? 0 : 1;
            $model->save();

            DB::commit();
            return $this->sendResponse($model->toArray(), trans('api.success'));
        }
        catch(\Exception $e)
        {
            DB::rollback();
            return $this->sendError($e->getMessage());
        }
    }

    /**
     * Timer en curso del usuario + cantidad de cargas sin vincular.
     */
    public function timerActual()
    {
        $user = request()->user();
        $autocerrado = $this->autocerrarOlvidado($user->id);
        $timer = TimeHora::where('user_id', $user->id)->where('estado', 'corriendo')->first();
        $esAdmin = $user->time_level === 5;

        return $this->sendResponse([
            'timer' => $timer ? $timer->toArray() : null,
            'pendientes' => TimeHora::where('user_id', $user->id)->where('estado', 'pendiente')->count(),
            'pendientes_equipo' => $esAdmin ? TimeHora::where('estado', 'pendiente')->count() : null,
            'ahora' => Carbon::now()->toIso8601String(),
            'aviso_horas' => config('themis.time.timer_aviso_horas'),
            'autocerrado' => $autocerrado,
        ], trans('api.success'));
    }

    /**
     * Pendientes de vincular agrupados por usuario (solo administradores).
     */
    public function pendientesResumen()
    {
        if (request()->user()->time_level !== 5) {
            return $this->sendError('No autorizado', 403);
        }

        $rows = TimeHora::where('estado', 'pendiente')
            ->join('users', 'users.id', '=', 'time_horas.user_id')
            ->groupBy('time_horas.user_id', 'users.name')
            ->orderBy('users.name')
            ->get([
                'time_horas.user_id',
                'users.name',
                DB::raw('count(*) as cantidad'),
                DB::raw('sum(time_horas.minutos) as minutos'),
                DB::raw('min(time_horas.fecha) as mas_antigua'),
            ]);

        return $this->sendResponse($rows->toArray(), trans('api.success'));
    }

    /**
     * Inicia un timer. Si ya hay uno corriendo, lo cierra (queda pendiente).
     */
    public function timerIniciar(Request $request)
    {
        try
        {
            DB::beginTransaction();
            $user = request()->user();

            $corriendo = TimeHora::where('user_id', $user->id)->where('estado', 'corriendo')->first();
            if ($corriendo) {
                $this->cerrarTimer($corriendo, []);
            }

            $ahora = Carbon::now();
            TimeHora::create([
                'user_id' => $user->id,
                'fecha' => $ahora->format('Y-m-d'),
                'minutos' => 0,
                'estado' => 'corriendo',
                'inicio' => $ahora,
                'descripcion' => $request->get('descripcion'),
            ]);
            DB::commit();
        }
        catch(\Exception $e)
        {
            DB::rollback();
            return $this->sendError($e->getMessage());
        }

        return $this->timerActual();
    }

    /**
     * Termina el timer en curso. Si llegan cliente, gestion y referencia queda
     * vinculada; si no, queda pendiente de vincular.
     */
    public function timerTerminar(Request $request)
    {
        try
        {
            DB::beginTransaction();
            $timer = TimeHora::where('user_id', request()->user()->id)->where('estado', 'corriendo')->first();
            if (!$timer) {
                throw new \Exception('No hay un timer en curso');
            }
            // Mientras el modal de terminar estuvo abierto el timer estuvo en pausa:
            // ese tiempo no se computa (el cliente informa cuantos segundos pasaron).
            $fin = Carbon::now()->subSeconds($this->segundosPausa($request));
            if ($fin->lt($timer->inicio)) {
                $fin = $timer->inicio->copy();
            }
            // Si se está vinculando (cliente+gestión+referencia), el tipo es obligatorio.
            if ($request->filled('cliente_id') && $request->filled('gestion_id') && $request->filled('referencia')) {
                $this->validate($request, ['tipo_facturacion' => 'required|in:abono,por_hora,no_facturable']);
            }
            $this->cerrarTimer($timer, $request->only(['cliente_id', 'gestion_id', 'referencia', 'descripcion', 'tipo_facturacion']), $fin);
            DB::commit();
        }
        catch(\Exception $e)
        {
            DB::rollback();
            return $this->sendError($e->getMessage());
        }

        return $this->timerActual();
    }

    /**
     * Reanuda un timer que estuvo en pausa (modal de terminar): corre el inicio
     * hacia adelante tanto como duro la pausa, para no computar ese tiempo.
     */
    public function timerReanudar(Request $request)
    {
        $timer = TimeHora::where('user_id', request()->user()->id)->where('estado', 'corriendo')->first();
        if ($timer) {
            $ahora = Carbon::now();
            $inicio = $timer->inicio->copy()->addSeconds($this->segundosPausa($request));
            $timer->inicio = $inicio->gt($ahora) ? $ahora : $inicio;
            $timer->save();
        }
        return $this->timerActual();
    }

    private function segundosPausa(Request $request)
    {
        // Tope de 24 hs para que un valor absurdo no desarme el registro
        return min(86400, max(0, (int) $request->get('pausado_seg', 0)));
    }

    public function timerDescartar()
    {
        TimeHora::where('user_id', request()->user()->id)->where('estado', 'corriendo')->delete();
        return $this->timerActual();
    }

    /**
     * Vincula una carga pendiente a cliente/gestion/referencia.
     */
    public function vincular($id, Request $request)
    {
        $this->validate($request, [
            'cliente_id' => 'required',
            'gestion_id' => 'required',
            'referencia' => 'required',
            'tipo_facturacion' => 'required|in:abono,por_hora,no_facturable',
        ]);

        $model = TimeHora::where('user_id', request()->user()->id)->where('estado', 'pendiente')->find($id);
        if (!$model) {
            return $this->sendError(trans('api.not_found'));
        }

        $model->fill($request->only(['cliente_id', 'gestion_id', 'referencia', 'descripcion', 'tipo_facturacion']));
        $model->facturar = $model->tipo_facturacion === TimeHora::TIPO_NO_FACTURABLE ? 0 : 1;
        $model->estado = 'vinculada';
        $model->save();

        return $this->sendResponse($model->toArray(), trans('api.success'));
    }

    private function cerrarTimer(TimeHora $timer, array $datos, $fin = null)
    {
        $fin = $fin ?: Carbon::now();
        $segundos = max(0, $fin->diffInSeconds($timer->inicio, true));
        // Redondeo hacia arriba a multiplos de 5, minimo 5
        $minutos = max(5, (int) (ceil($segundos / 60 / 5) * 5));

        $timer->fill(array_filter($datos, function ($v) { return $v !== null && $v !== ''; }));
        $timer->fin = $fin;
        $timer->minutos = $minutos;
        $timer->estado = ($timer->cliente_id && $timer->gestion_id && $timer->referencia) ? 'vinculada' : 'pendiente';
        // 'facturar' (booleano de los informes) se sincroniza con el tipo si quedó clasificada.
        if ($timer->tipo_facturacion) {
            $timer->facturar = $timer->tipo_facturacion === TimeHora::TIPO_NO_FACTURABLE ? 0 : 1;
        }
        $timer->save();
    }

    /**
     * Cierra el timer si lleva mas de timer_max_horas corriendo (se olvido de terminarlo).
     */
    private function autocerrarOlvidado($userId)
    {
        $timer = TimeHora::where('user_id', $userId)->where('estado', 'corriendo')->first();
        $max = (float) config('themis.time.timer_max_horas');
        if (!$timer || $max <= 0) {
            return false;
        }

        $limite = $timer->inicio->copy()->addMinutes((int) round($max * 60));
        if ($limite->isFuture()) {
            return false;
        }

        $timer->descripcion = trim($timer->descripcion . ' [Cerrado automaticamente: timer sin terminar]');
        $this->cerrarTimer($timer, [], $limite);
        return true;
    }

    private function inicioFin($fecha, $horaInicio, $horaFin)
    {
        if (!$horaInicio || !$horaFin) {
            return ['inicio' => null, 'fin' => null];
        }

        // La hora se ingresa en horario local (config themis.time.tz); se convierte
        // al instante UTC que se almacena, para que al mostrarla vuelva a verse igual.
        $tz = config('themis.time.tz', 'America/Argentina/Buenos_Aires');

        return [
            'inicio' => Carbon::createFromFormat('Y-m-d H:i', $fecha . ' ' . $horaInicio, $tz)->setTimezone('UTC'),
            'fin' => Carbon::createFromFormat('Y-m-d H:i', $fecha . ' ' . $horaFin, $tz)->setTimezone('UTC'),
        ];
    }
}
