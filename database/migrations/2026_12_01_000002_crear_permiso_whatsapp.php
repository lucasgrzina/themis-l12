<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos del modulo WhatsApp:
 *   - whatsapp:R  ver la bandeja y las conversaciones
 *   - whatsapp:U  operar (responder / enviar) -- se usa a partir de Fase 2
 *
 * Idempotente (NO por PermissionsSeeder, que hace Permission::truncate()). Por convencion todo
 * permiso nuevo se vincula a Superadmin; las recepcionistas reciben whatsapp:R/U desde Roles.
 */
return new class extends Migration
{
    private $permisos = [
        'whatsapp:R' => 'Ver WhatsApp',
        'whatsapp:U' => 'Operar WhatsApp',
    ];

    public function up(): void
    {
        $super = Role::where('name', 'Superadmin')->where('guard_name', 'web')->first();

        foreach ($this->permisos as $name => $display) {
            Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['display_name' => $display]
            );
            if ($super) {
                $super->givePermissionTo($name);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys($this->permisos))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
