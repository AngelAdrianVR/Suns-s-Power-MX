<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            [
                'name' => 'service_orders.breakdowns.create',
                'description' => 'Crear y editar despieces de materiales',
                'module' => 'Órdenes de servicio',
            ],
            [
                'name' => 'service_orders.breakdowns.sign',
                'description' => 'Firmar cada modificación realizada al despiece',
                'module' => 'Órdenes de servicio',
            ],
            [
                'name' => 'service_orders.breakdowns.approve',
                'description' => 'Aprobar despieces de técnicos instaladores',
                'module' => 'Órdenes de servicio',
            ],
            [
                'name' => 'service_orders.breakdowns.view_pending',
                'description' => 'Consultar la lista de despieces pendientes por aprobar',
                'module' => 'Órdenes de servicio',
            ],
            [
                'name' => 'service_orders.breakdowns.correct',
                'description' => 'Corregir listas de despieces de técnicos instaladores',
                'module' => 'Órdenes de servicio',
            ],
            [
                'name' => 'products.view_costs',
                'description' => 'Ver costos de productos',
                'module' => 'Productos',
            ],
        ];

        foreach ($permissions as $permissionData) {
            Permission::firstOrCreate(
                ['name' => $permissionData['name'], 'guard_name' => 'web'],
                [
                    'description' => $permissionData['description'],
                    'module' => $permissionData['module'],
                ]
            );
        }

        $roleNames = [
            'Director General',
            'Gerente Comercial',
            'Gerente de Operaciones',
            'Ingeniero Responsable',
            'Tecnico Instalador',
            'Técnico Instalador',
        ];

        $roles = Role::whereIn('name', $roleNames)->get()->keyBy('name');

        $assign = function (string $permissionName, array $names) use ($roles) {
            $permission = Permission::where('name', $permissionName)->where('guard_name', 'web')->first();
            if (! $permission) return;

            foreach ($names as $name) {
                if ($roles->has($name)) {
                    $roles->get($name)->givePermissionTo($permission);
                }
            }
        };

        $assign('service_orders.breakdowns.create', [
            'Director General',
            'Gerente Comercial',
            'Gerente de Operaciones',
            'Ingeniero Responsable',
            'Tecnico Instalador',
            'Técnico Instalador',
        ]);

        $assign('service_orders.breakdowns.sign', [
            'Director General',
            'Gerente Comercial',
            'Gerente de Operaciones',
            'Ingeniero Responsable',
            'Tecnico Instalador',
            'Técnico Instalador',
        ]);

        $assign('service_orders.breakdowns.approve', [
            'Director General',
            'Gerente de Operaciones',
        ]);

        $assign('service_orders.breakdowns.view_pending', [
            'Director General',
            'Gerente de Operaciones',
            'Gerente Comercial',
        ]);

        $assign('service_orders.breakdowns.correct', [
            'Director General',
            'Gerente de Operaciones',
            'Ingeniero Responsable',
        ]);

        $assign('products.view_costs', [
            'Director General',
            'Gerente Comercial',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::whereIn('name', [
            'service_orders.breakdowns.create',
            'service_orders.breakdowns.sign',
            'service_orders.breakdowns.approve',
            'service_orders.breakdowns.view_pending',
            'service_orders.breakdowns.correct',
        ])->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
