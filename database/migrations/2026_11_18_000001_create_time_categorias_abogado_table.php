<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Catalogo de categorias de abogado del Time (antes era texto libre).
 *
 *  - Crea time_categorias_abogado y la siembra con las categorias ya en uso
 *    (users.categoria_abogado y time_tarifas.categoria) mas las historicas sugeridas.
 *  - users.categoria_abogado (texto)  -> users.categoria_abogado_id (FK)
 *  - time_tarifas.categoria (texto)   -> time_tarifas.categoria_id (FK)
 *    (NULL = sin categoria / tarifa base). Las columnas de texto se eliminan.
 *  - Registra el permiso time-categorias-abogados:C/R/U/D (ABM del catalogo),
 *    vinculado a Superadmin.
 */
return new class extends Migration
{
    private string $slug = 'time-categorias-abogados';
    private string $nombreModulo = 'Time: Categorias de abogados';

    public function up(): void
    {
        Schema::create('time_categorias_abogado', function (Blueprint $table) {
            $table->increments('id');
            $table->string('nombre', 50);
            $table->timestamps();
            $table->softDeletes();
        });

        // 1) Siembra
        $now = now();
        $existentes = DB::table('users')->whereNotNull('categoria_abogado')->pluck('categoria_abogado')
            ->merge(DB::table('time_tarifas')->whereNotNull('categoria')->pluck('categoria'))
            ->merge(['Semi Sr', 'Sr', 'Director', 'Abono']);
        $vistas = [];
        foreach ($existentes as $nombre) {
            $nombre = trim((string) $nombre);
            $clave = mb_strtolower($nombre);
            if ($nombre === '' || isset($vistas[$clave])) {
                continue;
            }
            $vistas[$clave] = true;
            DB::table('time_categorias_abogado')->insert(['nombre' => $nombre, 'created_at' => $now, 'updated_at' => $now]);
        }

        // 2) Columnas FK
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('categoria_abogado_id')->nullable()->after('time_level');
            $table->foreign('categoria_abogado_id')->references('id')->on('time_categorias_abogado');
        });
        Schema::table('time_tarifas', function (Blueprint $table) {
            $table->unsignedInteger('categoria_id')->nullable()->after('cliente_id');
            $table->foreign('categoria_id')->references('id')->on('time_categorias_abogado');
        });

        // 3) Backfill por nombre (sin distinguir mayusculas/espacios)
        DB::statement('UPDATE users u JOIN time_categorias_abogado c ON LOWER(TRIM(u.categoria_abogado)) = LOWER(c.nombre) SET u.categoria_abogado_id = c.id');
        DB::statement('UPDATE time_tarifas t JOIN time_categorias_abogado c ON LOWER(TRIM(t.categoria)) = LOWER(c.nombre) SET t.categoria_id = c.id');

        // 4) Se eliminan las columnas de texto (el indice de lookup usaba categoria)
        Schema::table('time_tarifas', function (Blueprint $table) {
            $table->dropIndex('time_tarifas_lookup_idx');
            $table->dropColumn('categoria');
            $table->index(['cliente_id', 'categoria_id', 'vigencia_desde'], 'time_tarifas_lookup_idx');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('categoria_abogado');
        });

        // 5) Modulo y permisos
        if (!DB::table('acciones_controladas')->where('nombre_permiso', $this->slug)->exists()) {
            DB::table('acciones_controladas')->insert([
                'nombre' => $this->nombreModulo, 'nombre_permiso' => $this->slug,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $superadmin = \Spatie\Permission\Models\Role::where('name', 'Superadmin')->where('guard_name', 'web')->first();
        foreach (['C', 'R', 'U', 'D'] as $op) {
            Permission::firstOrCreate(
                ['name' => "{$this->slug}:$op", 'guard_name' => 'web'],
                ['display_name' => "$op {$this->nombreModulo}"]
            );
            if ($superadmin) {
                $superadmin->givePermissionTo("{$this->slug}:$op");
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('categoria_abogado', 50)->nullable()->after('time_level');
        });
        Schema::table('time_tarifas', function (Blueprint $table) {
            $table->string('categoria', 50)->nullable()->after('cliente_id');
        });
        DB::statement('UPDATE users u JOIN time_categorias_abogado c ON c.id = u.categoria_abogado_id SET u.categoria_abogado = c.nombre');
        DB::statement('UPDATE time_tarifas t JOIN time_categorias_abogado c ON c.id = t.categoria_id SET t.categoria = c.nombre');

        Schema::table('time_tarifas', function (Blueprint $table) {
            $table->dropIndex('time_tarifas_lookup_idx');
            $table->dropForeign(['categoria_id']);
            $table->dropColumn('categoria_id');
            $table->index(['cliente_id', 'categoria', 'vigencia_desde'], 'time_tarifas_lookup_idx');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['categoria_abogado_id']);
            $table->dropColumn('categoria_abogado_id');
        });

        Schema::dropIfExists('time_categorias_abogado');
        Permission::where('name', 'like', "{$this->slug}:%")->delete();
        DB::table('acciones_controladas')->where('nombre_permiso', $this->slug)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
