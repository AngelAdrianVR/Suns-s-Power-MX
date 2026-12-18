<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        [
            'name' => 'attendance.clock',
            'description' => 'Registrar entrada y salida de la propia jornada laboral',
            'module' => 'Recursos Humanos',
        ],
        [
            'name' => 'attendance.index',
            'description' => 'Consultar y filtrar los registros de asistencia del personal',
            'module' => 'Recursos Humanos',
        ],
        [
            'name' => 'attendance.export',
            'description' => 'Exportar reportes de asistencia en Excel y PDF',
            'module' => 'Recursos Humanos',
        ],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::PERMISSIONS as $permission) {
            $permissionId = DB::table('permissions')
                ->where('name', $permission['name'])
                ->where('guard_name', 'web')
                ->value('id');

            if (! $permissionId) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $permission['name'],
                    'description' => $permission['description'],
                    'module' => $permission['module'],
                    'guard_name' => 'web',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // El rol Admin recibe todos los permisos del módulo.
            $adminRoleId = DB::table('roles')
                ->where('name', 'Admin')
                ->where('guard_name', 'web')
                ->value('id');

            if ($adminRoleId) {
                $this->assignPermission($adminRoleId, $permissionId);
            }

            // El personal operativo puede registrar su propia jornada.
            if ($permission['name'] === 'attendance.clock') {
                $roleIds = DB::table('roles')
                    ->where('guard_name', 'web')
                    ->where('name', '!=', 'Admin')
                    ->pluck('id');

                foreach ($roleIds as $roleId) {
                    $this->assignPermission($roleId, $permissionId);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('name', array_column(self::PERMISSIONS, 'name'))
            ->where('guard_name', 'web')
            ->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function assignPermission(int $roleId, int $permissionId): void
    {
        $exists = DB::table('role_has_permissions')
            ->where('role_id', $roleId)
            ->where('permission_id', $permissionId)
            ->exists();

        if (! $exists) {
            DB::table('role_has_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }
    }
};
