<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const MANAGE_PERMISSION = 'attendance.manage';
    private const CLOCK_PERMISSION = 'attendance.clock';

    public function up(): void
    {
        $now = now();

        $manageId = DB::table('permissions')
            ->where('name', self::MANAGE_PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if (! $manageId) {
            $manageId = DB::table('permissions')->insertGetId([
                'name' => self::MANAGE_PERMISSION,
                'description' => 'Gestionar asistencias de todo el personal: registrar entradas, salidas y breaks de cualquier colaborador',
                'module' => 'Recursos Humanos',
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // El rol Admin recibe por defecto la gestión de asistencias.
        $adminRoleId = DB::table('roles')
            ->where('name', 'Admin')
            ->where('guard_name', 'web')
            ->value('id');

        if ($adminRoleId) {
            $exists = DB::table('role_has_permissions')
                ->where('role_id', $adminRoleId)
                ->where('permission_id', $manageId)
                ->exists();

            if (! $exists) {
                DB::table('role_has_permissions')->insert([
                    'role_id' => $adminRoleId,
                    'permission_id' => $manageId,
                ]);
            }
        }

        // El registro de la propia jornada ya no requiere permiso: todos los usuarios pueden hacerlo.
        $clockId = DB::table('permissions')
            ->where('name', self::CLOCK_PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if ($clockId) {
            DB::table('role_has_permissions')->where('permission_id', $clockId)->delete();
            DB::table('model_has_permissions')->where('permission_id', $clockId)->delete();
            DB::table('permissions')->where('id', $clockId)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $now = now();

        $clockId = DB::table('permissions')
            ->where('name', self::CLOCK_PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if (! $clockId) {
            $clockId = DB::table('permissions')->insertGetId([
                'name' => self::CLOCK_PERMISSION,
                'description' => 'Registrar entrada y salida de la propia jornada laboral',
                'module' => 'Recursos Humanos',
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $manageId = DB::table('permissions')
            ->where('name', self::MANAGE_PERMISSION)
            ->where('guard_name', 'web')
            ->value('id');

        if ($manageId) {
            DB::table('role_has_permissions')->where('permission_id', $manageId)->delete();
            DB::table('model_has_permissions')->where('permission_id', $manageId)->delete();
            DB::table('permissions')->where('id', $manageId)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
