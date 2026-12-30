<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'warehouse.reconciliation' => [
            'description' => 'Consultar y gestionar las conciliaciones de materiales del almacén',
            'module' => 'Almacén',
        ],
        'clients.index' => [
            'description' => 'Ver directorio de clientes',
            'module' => 'Clientes',
        ],
        'clients.view_balance' => [
            'description' => 'Ver saldo pendiente de clientes',
            'module' => 'Clientes',
        ],
        'sales.view_sales_amount' => [
            'description' => 'Ver montos y valores de venta de las órdenes',
            'module' => 'Ordenes de servicio',
        ],
        'collection.show' => [
            'description' => 'Ver pagos próximos y vencidos',
            'module' => 'Cobranza',
        ],
    ];

    private const RECONCILIATION_ROLES = [
        'Ingeniero Responsable',
        'Ingeniero responsable',
        'Gerente de Operaciones',
        'Gerente Operaciones',
        'Almacenista',
        'Almacén',
        'Almacen',
    ];

    private const OPERATIONS_MANAGER_ROLES = [
        'Gerente de Operaciones',
        'Gerente Operaciones',
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::PERMISSIONS as $name => $meta) {
            $exists = DB::table('permissions')
                ->where('name', $name)
                ->where('guard_name', 'web')
                ->exists();

            if (! $exists) {
                DB::table('permissions')->insert([
                    'name' => $name,
                    'description' => $meta['description'],
                    'module' => $meta['module'],
                    'guard_name' => 'web',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $this->assignToRoles('warehouse.reconciliation', self::RECONCILIATION_ROLES);

        foreach (['clients.index', 'clients.view_balance', 'sales.view_sales_amount', 'collection.show'] as $permission) {
            $this->assignToRoles($permission, self::OPERATIONS_MANAGER_ROLES);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $this->removeFromRoles('warehouse.reconciliation', ['Ingeniero Responsable', 'Ingeniero responsable']);

        foreach (['clients.index', 'clients.view_balance', 'sales.view_sales_amount', 'collection.show'] as $permission) {
            $this->removeFromRoles($permission, self::OPERATIONS_MANAGER_ROLES);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function assignToRoles(string $permissionName, array $roleNames): void
    {
        $permissionId = DB::table('permissions')
            ->where('name', $permissionName)
            ->where('guard_name', 'web')
            ->value('id');

        if (! $permissionId) {
            return;
        }

        $roleIds = DB::table('roles')
            ->whereIn('name', $roleNames)
            ->where('guard_name', 'web')
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            $alreadyAssigned = DB::table('role_has_permissions')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->exists();

            if (! $alreadyAssigned) {
                DB::table('role_has_permissions')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    private function removeFromRoles(string $permissionName, array $roleNames): void
    {
        $permissionId = DB::table('permissions')
            ->where('name', $permissionName)
            ->where('guard_name', 'web')
            ->value('id');

        if (! $permissionId) {
            return;
        }

        $roleIds = DB::table('roles')
            ->whereIn('name', $roleNames)
            ->where('guard_name', 'web')
            ->pluck('id');

        if ($roleIds->isNotEmpty()) {
            DB::table('role_has_permissions')
                ->whereIn('role_id', $roleIds)
                ->where('permission_id', $permissionId)
                ->delete();
        }
    }
};
