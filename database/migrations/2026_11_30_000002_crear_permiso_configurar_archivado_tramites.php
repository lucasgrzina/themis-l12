<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Agrega la operacion extra "Configurar archivado" (CA) al permiso "Tramites",
 * al lado de C/R/U/D y DC. Resulta en el permiso `tramites:CA`, que gatea la
 * ruedita de configuracion del archivado automatico en Informes > Tramites historicos.
 *
 * Migracion idempotente (NO por PermissionsSeeder, que hace Permission::truncate()).
 * Por convencion, todo permiso nuevo se vincula a Superadmin (no a Administrador).
 */
return new class extends Migration
{
    private string $name = 'tramites:CA';

    public function up(): void
    {
        Permission::firstOrCreate(
            ['name' => $this->name, 'guard_name' => 'web'],
            ['display_name' => 'Configurar archivado Tramites']
        );

        $super = Role::where('name', 'Superadmin')->where('guard_name', 'web')->first();
        if ($super) {
            $super->givePermissionTo($this->name);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', $this->name)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
