<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Configuracion por area del archivado automatico de tramites
 * (reemplaza ARCHIVADO_ANTIGUEDAD_ANIOS, ARCHIVADO_USUARIO_SISTEMA_ID,
 * ARCHIVADO_INFORME_EMAILS y ARCHIVADO_ESTADOS del .env).
 *
 *  - archivado_configuraciones: una fila por area (activo, antiguedad, estados,
 *    usuario que figura como "archivante"; null = Sistema).
 *  - archivado_configuracion_usuarios: usuarios a avisar, con canal email y/o Teams.
 *
 * Carga inicial: crea una fila por cada area existente. Previsional queda activo con
 * los valores que hoy estan en config/themis.php (derivados del .env); el resto queda
 * inactivo y sin estados hasta que se configuren desde la pantalla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archivado_configuraciones', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('area_id')->unique();
            $table->boolean('activo')->default(false);
            $table->unsignedTinyInteger('antiguedad_anios')->default(2);
            $table->text('estados')->nullable();              // JSON: ids de estado_tramites
            $table->integer('usuario_sistema_id')->nullable(); // null = Sistema
            $table->timestamps();
        });

        Schema::create('archivado_configuracion_usuarios', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('configuracion_id');
            $table->integer('user_id');
            $table->boolean('notificar_email')->default(true);
            $table->boolean('notificar_teams')->default(false);
            $table->timestamps();

            $table->unique(['configuracion_id', 'user_id'], 'archivado_cfg_usuarios_unique');
            $table->foreign('configuracion_id')
                ->references('id')->on('archivado_configuraciones')
                ->onDelete('cascade');
        });

        $this->sembrar();
    }

    public function down(): void
    {
        Schema::dropIfExists('archivado_configuracion_usuarios');
        Schema::dropIfExists('archivado_configuraciones');
    }

    private function sembrar(): void
    {
        $cfg   = (array) config('themis.archivado', []);
        $ahora = now();

        $anios = (int) ($cfg['antiguedad_anios'] ?? 2);
        if ($anios < 1) {
            $anios = 2;
        }
        $estadosPrevisional = array_values(array_map('intval', (array) ($cfg['estados_beneficio_acordado'] ?? [515, 516])));
        $usuarioSistema     = $cfg['usuario_sistema_id'] ?? null;
        $emails             = (array) ($cfg['informe_emails'] ?? []);

        $areas = DB::table('areas')->whereNull('deleted_at')->orderBy('id')->pluck('id');

        foreach ($areas as $areaId) {
            $esPrevisional = ((int) $areaId === 1);

            $configId = DB::table('archivado_configuraciones')->insertGetId([
                'area_id'            => $areaId,
                'activo'             => $esPrevisional,
                'antiguedad_anios'   => $anios,
                'estados'            => json_encode($esPrevisional ? $estadosPrevisional : []),
                'usuario_sistema_id' => $esPrevisional ? $usuarioSistema : null,
                'created_at'         => $ahora,
                'updated_at'         => $ahora,
            ]);

            if (! $esPrevisional) {
                continue;
            }

            // Los emails del .env se convierten en usuarios (si coinciden con un usuario del sistema).
            foreach ($emails as $email) {
                $userId = DB::table('users')->whereNull('deleted_at')->where('email', $email)->value('id');
                if ($userId) {
                    DB::table('archivado_configuracion_usuarios')->insert([
                        'configuracion_id' => $configId,
                        'user_id'          => $userId,
                        'notificar_email'  => true,
                        'notificar_teams'  => false,
                        'created_at'       => $ahora,
                        'updated_at'       => $ahora,
                    ]);
                }
            }
        }
    }
};
