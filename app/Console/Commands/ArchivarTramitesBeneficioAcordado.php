<?php

namespace App\Console\Commands;

use App\Exports\TramitesArchivadosExport;
use App\Models\ArchivadoConfiguracion;
use App\Models\TramiteCliente;
use App\Services\TeamsNotifier;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Archiva automaticamente los tramites cuyo estado y antiguedad (fecha_inicio) cumplen
 * la configuracion de cada AREA (Informes > Tramites historicos > ruedita) y que aun no
 * estan archivados, y genera un informe (Excel) por area con los tramites afectados para
 * la posterior destruccion de la carpeta fisica.
 *
 * Por cada area ACTIVA se usan sus propios: estados, antiguedad en anios, usuario que
 * figura como "archivante" (null = Sistema) y usuarios a avisar (email y/o Teams).
 *
 * Pensado para correr una vez por dia (00:00) desde el scheduler.
 */
class ArchivarTramitesBeneficioAcordado extends Command
{
    protected $signature = 'tramites:archivar-beneficio-acordado
        {--dry-run : No modifica la base ni avisa a nadie; solo genera el informe de candidatos}
        {--area= : Procesa solo esta area (id); por defecto todas las areas activas}
        {--anios= : Sobrescribe la antiguedad (en anios) definida en la configuracion del area}
        {--fecha= : Fecha de corte explicita (YYYY-MM-DD); tiene prioridad sobre --anios}';

    protected $description = 'Archiva tramites antiguos segun la configuracion de cada area y genera el informe para destruccion de carpeta fisica';

    public function handle(): int
    {
        $cfg    = config('themis.archivado');
        $chunk  = max(1, (int) $cfg['chunk']);
        $dryRun = (bool) $this->option('dry-run');

        if ($this->option('fecha') && $this->parsearFecha($this->option('fecha')) === null) {
            $this->error('La opcion --fecha debe tener formato YYYY-MM-DD.');
            return self::FAILURE;
        }

        $configs = ArchivadoConfiguracion::with(['area', 'usuarios.user'])
            ->where('activo', true)
            ->when($this->option('area'), function ($q, $areaId) {
                $q->where('area_id', (int) $areaId);
            })
            ->orderBy('area_id')
            ->get();

        if ($configs->isEmpty()) {
            $this->info('No hay areas con el archivado automatico activo. Nada para hacer.');
            Log::info('[archivado] Sin areas activas.');
            return self::SUCCESS;
        }

        $fallos = 0;
        foreach ($configs as $config) {
            try {
                $this->procesarArea($config, $cfg['informe_dir'], $chunk, $dryRun);
            } catch (\Throwable $e) {
                // Un area con problemas no debe impedir que se procesen las demas.
                $fallos++;
                $this->error("Area {$config->area_id}: " . $e->getMessage());
                Log::error('[archivado] Error procesando el area.', [
                    'area_id' => $config->area_id,
                    'error'   => $e->getMessage(),
                ]);
            }
        }

        return $fallos > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function procesarArea(ArchivadoConfiguracion $config, string $informeDir, int $chunk, bool $dryRun): void
    {
        $areaNombre = optional($config->area)->nombre ?: ('Area ' . $config->area_id);
        $estados    = $config->estados_ids;
        $prefijo    = ($dryRun ? '[DRY-RUN] ' : '') . "[{$areaNombre}] ";

        if (empty($estados)) {
            $this->warn($prefijo . 'Sin estados configurados; se omite el area.');
            Log::warning('[archivado] Area activa sin estados configurados.', ['area_id' => $config->area_id]);
            return;
        }

        $cutoff            = $this->resolverFechaCorte((int) $config->antiguedad_anios);
        $fechaArchivoStore = Carbon::now()->toDateString();

        $this->info(sprintf(
            '%sArchivando tramites con estado %s, fecha_inicio <= %s (no archivados).',
            $prefijo,
            implode(',', $estados),
            $cutoff->toDateString()
        ));

        // Query base: area + estados objetivo + antiguedad + no archivados.
        // whereDate opera sobre la columna real (Y-m-d), no sobre el accessor d/m/Y.
        $baseQuery = TramiteCliente::query()
            ->where('area_id', $config->area_id)
            ->whereIn('estado_tramite_id', $estados)
            ->whereDate('fecha_inicio', '<=', $cutoff->toDateString())
            ->where(function ($q) {
                $q->whereNull('archivar')->orWhere('archivar', false);
            });

        $ids   = (clone $baseQuery)->orderBy('id')->pluck('id');
        $total = $ids->count();

        if ($total === 0) {
            $this->info($prefijo . 'No hay tramites que archivar. No se genera informe.');
            Log::info('[archivado] Sin tramites candidatos.', [
                'area_id' => $config->area_id,
                'cutoff'  => $cutoff->toDateString(),
            ]);
            return;
        }

        $this->info($prefijo . "Tramites candidatos: {$total}");

        // 1) Armar el informe (estado previo al archivado).
        $rows = $this->construirFilas($ids, $chunk, $fechaArchivoStore, $dryRun);

        // 2) Aplicar el archivado (salvo dry-run). usuario_sistema_id null = "Sistema".
        $afectados = 0;
        if (! $dryRun) {
            $usuarioId = $config->usuario_sistema_id;
            $bar = $this->output->createProgressBar((int) ceil($total / $chunk));
            foreach ($ids->chunk($chunk) as $lote) {
                $afectados += DB::transaction(function () use ($lote, $usuarioId, $fechaArchivoStore) {
                    return TramiteCliente::whereIn('id', $lote->all())->update([
                        'archivar'           => true,
                        'fecha_archivo'      => $fechaArchivoStore,
                        'usuario_archivo_id' => $usuarioId,
                        'updated_at'         => Carbon::now(),
                    ]);
                });
                $bar->advance();
            }
            $bar->finish();
            $this->newLine();
        }

        // 3) Guardar el informe.
        $rutaRelativa = $this->guardarInforme($rows, $informeDir, $areaNombre, $dryRun);
        $rutaAbsoluta = Storage::disk('local')->path($rutaRelativa);
        $this->info($prefijo . "Informe generado: {$rutaAbsoluta}");

        // 4) Avisos a los usuarios configurados (email y/o Teams).
        $this->avisarUsuarios($config, $areaNombre, $rutaRelativa, $total, $dryRun);

        Log::info('[archivado] Area procesada.', [
            'area_id'    => $config->area_id,
            'dry_run'    => $dryRun,
            'candidatos' => $total,
            'archivados' => $dryRun ? 0 : $afectados,
            'cutoff'     => $cutoff->toDateString(),
            'informe'    => $rutaRelativa,
        ]);

        $this->info($dryRun
            ? "{$prefijo}{$total} candidatos (no se modifico la base)."
            : "{$prefijo}Listo: {$afectados} tramites archivados.");
    }

    private function parsearFecha(string $valor): ?Carbon
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $valor)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** --fecha explicita, o bien --anios, o bien hoy - antiguedad configurada en el area. */
    private function resolverFechaCorte(int $aniosArea): Carbon
    {
        if ($this->option('fecha')) {
            return $this->parsearFecha($this->option('fecha'));
        }

        $anios = $this->option('anios') !== null
            ? (int) $this->option('anios')
            : $aniosArea;

        return Carbon::today()->subYears($anios);
    }

    /**
     * @param  \Illuminate\Support\Collection<int,int>  $ids
     * @return array<int,array<int,mixed>>
     */
    private function construirFilas($ids, int $chunk, string $fechaArchivoStore, bool $dryRun): array
    {
        $rows = [];
        $fechaArchivoShow = Carbon::parse($fechaArchivoStore)->format('d/m/Y');

        foreach ($ids->chunk($chunk) as $lote) {
            $tramites = TramiteCliente::with(['cliente', 'estado'])
                ->whereIn('id', $lote->all())
                ->orderBy('id')
                ->get();

            foreach ($tramites as $t) {
                $rows[] = [
                    $t->id,
                    $t->expediente,
                    optional($t->cliente)->nombre_completo,
                    optional($t->cliente)->cuit,
                    optional($t->cliente)->ubicacion_carpeta,
                    optional($t->estado)->nombre,
                    $t->fecha_inicio,     // accessor -> d/m/Y
                    $t->nro_beneficio,
                    $t->fecha_beneficio,  // accessor -> d/m/Y
                    $dryRun ? '(dry-run)' : $fechaArchivoShow,
                ];
            }
        }

        return $rows;
    }

    /** @param array<int,array<int,mixed>> $rows */
    private function guardarInforme(array $rows, string $dir, string $areaNombre, bool $dryRun): string
    {
        $dir = trim($dir, '/');
        $nombre = sprintf(
            'informe_archivado_%s%s_%s.xlsx',
            Str::slug($areaNombre),
            $dryRun ? '_dryrun' : '',
            Carbon::now()->format('Ymd_His')
        );
        $ruta = "{$dir}/{$nombre}";

        Storage::disk('local')->makeDirectory($dir);
        Excel::store(new TramitesArchivadosExport($rows), $ruta, 'local');

        return $ruta;
    }

    /**
     * Avisa a los usuarios configurados en el area: por email (con el Excel adjunto) y/o por
     * Teams (resumen; Teams no lleva adjunto). En dry-run NO se avisa a nadie, solo se informa
     * a quien se avisaria. Se omiten usuarios dados de baja, eliminados o sin email.
     */
    private function avisarUsuarios(ArchivadoConfiguracion $config, string $areaNombre, string $rutaRelativa, int $total, bool $dryRun): void
    {
        $destinos = $config->usuarios->filter(function ($u) {
            return $u->user && $u->user->activo && $u->user->email;
        });

        $emails = $destinos->where('notificar_email', true)->map(function ($u) {
            return $u->user->email;
        })->unique()->values()->all();

        $teams = $destinos->where('notificar_teams', true)->map(function ($u) {
            return $u->user->email;
        })->unique()->values()->all();

        if (empty($emails) && empty($teams)) {
            return;
        }

        if ($dryRun) {
            $this->info(sprintf(
                '[DRY-RUN] Se avisaria por email a: %s | por Teams a: %s',
                $emails ? implode(', ', $emails) : '-',
                $teams ? implode(', ', $teams) : '-'
            ));
            return;
        }

        if ($emails) {
            $this->enviarEmail($emails, $areaNombre, $rutaRelativa, $total);
        }
        if ($teams) {
            $this->enviarTeams($teams, $areaNombre, $rutaRelativa, $total);
        }
    }

    /** @param array<int,string> $emails */
    private function enviarEmail(array $emails, string $areaNombre, string $rutaRelativa, int $total): void
    {
        $rutaAbsoluta = Storage::disk('local')->path($rutaRelativa);
        $asunto = sprintf('Informe de archivado automático (%s) - %s trámites', $areaNombre, $total);

        try {
            \Mail::raw(
                "Se adjunta el informe de trámites archivados automáticamente.\nÁrea: {$areaNombre}\nTotal: {$total}\nArchivo: {$rutaRelativa}",
                function ($message) use ($emails, $asunto, $rutaAbsoluta) {
                    $message->to($emails)
                        ->subject($asunto)
                        ->attach($rutaAbsoluta);
                }
            );
            $this->info('Informe enviado por email a: ' . implode(', ', $emails));
        } catch (\Throwable $e) {
            $this->warn('No se pudo enviar el informe por email: ' . $e->getMessage());
            Log::warning('[archivado] Error enviando informe por email.', ['error' => $e->getMessage()]);
        }
    }

    /** @param array<int,string> $emails */
    private function enviarTeams(array $emails, string $areaNombre, string $rutaRelativa, int $total): void
    {
        $teams = app(TeamsNotifier::class);

        if (! $teams->habilitado()) {
            $this->warn('Teams no esta habilitado (TEAMS_ENABLED / TEAMS_WEBHOOK_URL); no se envian avisos por Teams.');
            return;
        }

        $archivo = basename($rutaRelativa);
        $dias    = 7;

        // Link de descarga firmado y con vencimiento (sin login). Ruta relativa + APP_URL.
        $url = rtrim((string) config('app.url'), '/') . URL::temporarySignedRoute(
            'archivado.informe',
            now()->addDays($dias),
            ['archivo' => $archivo],
            false
        );

        $titulo = "Archivado automático ({$areaNombre}): {$total} trámites";
        $texto  = "Se archivaron {$total} trámites del área {$areaNombre}. "
            . "El informe con la ubicación de las carpetas físicas es: {$archivo}. "
            . "El link de descarga vence en {$dias} días.";

        $ok = 0;
        foreach ($emails as $email) {
            if ($teams->enviar($email, $titulo, $texto, $url, 'Descargar informe')) {
                $ok++;
            }
        }
        $this->info("Aviso por Teams: {$ok}/" . count($emails) . ' enviados.');
    }
}
