<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\Area;
use App\Models\ArchivadoConfiguracion;
use App\Models\EstadoTramite;
use App\Services\TeamsNotifier;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Configuracion por area del archivado automatico de tramites
 * (Informes > Tramites historicos > ruedita).
 * Gateada por el permiso `tramites:CA` (chequeo in-controller, como el resto de la app).
 */
class ArchivadoConfiguracionAPIController extends AppBaseController
{
    private const PERMISO = 'tramites:CA';

    public function show($areaId, Request $request)
    {
        if (! $request->user()->can(self::PERMISO)) {
            return $this->sendError('No tiene permiso para configurar el archivado.', 403);
        }

        $area = Area::find($areaId);
        if (empty($area)) {
            return $this->sendError(trans('api.not_found'), 404);
        }

        $cfg = ArchivadoConfiguracion::paraArea($area->id);

        $usuarios = $cfg->usuarios->map(function ($u) {
            $user = $u->user;
            return [
                'user_id'         => $u->user_id,
                'name'            => $user ? $user->name : '(usuario eliminado)',
                'email'           => $user ? $user->email : null,
                'activo'          => $user ? (bool) $user->activo : false,
                'notificar_email' => (bool) $u->notificar_email,
                'notificar_teams' => (bool) $u->notificar_teams,
            ];
        })->values();

        return $this->sendResponse([
            'area'             => ['id' => $area->id, 'nombre' => $area->nombre],
            'config'           => [
                'activo'             => (bool) $cfg->activo,
                'antiguedad_anios'   => (int) $cfg->antiguedad_anios,
                'estados'            => $cfg->estados_ids,
                'usuario_sistema_id' => $cfg->usuario_sistema_id,
                'usuarios'           => $usuarios,
            ],
            'combos'           => [
                'estados'  => EstadoTramite::where('area_id', $area->id)->orderBy('nombre')->get(['id', 'nombre', 'vigente']),
                'usuarios' => User::where('activo', true)->whereNotNull('email')->where('email', '!=', '')
                    ->orderBy('name')->get(['id', 'name', 'email']),
            ],
            'teams_habilitado' => (bool) app(TeamsNotifier::class)->habilitado(),
        ], trans('api.success'));
    }

    public function update($areaId, Request $request)
    {
        if (! $request->user()->can(self::PERMISO)) {
            return $this->sendError('No tiene permiso para configurar el archivado.', 403);
        }

        $area = Area::find($areaId);
        if (empty($area)) {
            return $this->sendError(trans('api.not_found'), 404);
        }

        $validator = Validator::make($request->all(), [
            'activo'                      => 'required|boolean',
            'antiguedad_anios'            => 'required|integer|min:1|max:50',
            'estados'                     => 'nullable|array',
            'estados.*'                   => 'integer|distinct|exists:estado_tramites,id,area_id,' . $area->id . ',deleted_at,NULL',
            'usuario_sistema_id'          => 'nullable|integer|exists:users,id',
            'usuarios'                    => 'nullable|array',
            'usuarios.*.user_id'          => 'required|integer|distinct|exists:users,id',
            'usuarios.*.notificar_email'  => 'nullable|boolean',
            'usuarios.*.notificar_teams'  => 'nullable|boolean',
        ], [
            'antiguedad_anios.min'      => 'La antigüedad debe ser de al menos 1 año.',
            'antiguedad_anios.max'      => 'La antigüedad no puede superar los 50 años.',
            'antiguedad_anios.required' => 'Indique la antigüedad en años.',
            'estados.*.exists'          => 'Hay un estado que no pertenece a esta área.',
            'usuarios.*.user_id.distinct' => 'Un usuario figura más de una vez en los avisos.',
        ]);

        $validator->after(function ($v) use ($request) {
            if ($request->boolean('activo') && empty($request->input('estados'))) {
                $v->errors()->add('estados', 'Para activar el archivado automático seleccione al menos un estado.');
            }
        });

        if ($validator->fails()) {
            return $this->sendError($validator->errors()->first(), 422);
        }

        DB::transaction(function () use ($request, $area) {
            $cfg = ArchivadoConfiguracion::firstOrNew(['area_id' => $area->id]);
            $cfg->activo             = $request->boolean('activo');
            $cfg->antiguedad_anios   = (int) $request->input('antiguedad_anios');
            $cfg->estados            = array_values(array_map('intval', (array) $request->input('estados', [])));
            $cfg->usuario_sistema_id = $request->filled('usuario_sistema_id') ? (int) $request->input('usuario_sistema_id') : null;
            $cfg->save();

            $cfg->usuarios()->delete();
            foreach ((array) $request->input('usuarios', []) as $u) {
                $cfg->usuarios()->create([
                    'user_id'         => (int) $u['user_id'],
                    'notificar_email' => ! empty($u['notificar_email']),
                    'notificar_teams' => ! empty($u['notificar_teams']),
                ]);
            }
        });

        return $this->show($area->id, $request);
    }
}
