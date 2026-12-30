<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RoleOrderDetailAndReconciliationAccessTest extends TestCase
{
    use RefreshDatabase;

    private function makeRoleUser(Branch $branch, string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function makeScenario(): array
    {
        $branch = Branch::firstOrCreate(['name' => 'Matriz Roles'], ['is_active' => true]);
        $client = Client::create([
            'branch_id' => $branch->id,
            'name' => 'Cliente Roles',
            'tax_id' => 'XAXX010101000',
        ]);
        $order = ServiceOrder::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'status' => 'En Proceso',
            'total_amount' => 15000,
        ]);

        return [
            $branch,
            $client,
            $order,
            $this->makeRoleUser($branch, 'Técnico Instalador'),
            $this->makeRoleUser($branch, 'Ingeniero Responsable'),
            $this->makeRoleUser($branch, 'Gerente de Operaciones'),
            $this->makeRoleUser($branch, 'Almacenista'),
        ];
    }

    public function test_order_detail_exposes_simplified_view_flags_for_technician_and_engineer(): void
    {
        [, , $order, $technician, $engineer, $manager] = $this->makeScenario();

        $this->actingAs($technician)
            ->get(route('service-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/Show')
                ->where('is_technician', true)
                ->where('is_engineer', false)
            );

        $this->actingAs($engineer)
            ->get(route('service-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/Show')
                ->where('is_technician', false)
                ->where('is_engineer', true)
            );

        $this->actingAs($manager)
            ->get(route('service-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ServiceOrders/Show')
                ->where('is_technician', false)
                ->where('is_engineer', false)
            );
    }

    public function test_engineer_operations_manager_and_warehouse_users_see_reconciliations_permission(): void
    {
        [, , $order, $technician, $engineer, $manager, $warehouse] = $this->makeScenario();

        foreach ([$engineer, $manager, $warehouse] as $user) {
            $response = $this->actingAs($user)->get(route('service-orders.show', $order))->assertOk();
            $permissions = $response->inertiaProps('auth.permissions');

            $this->assertContains('warehouse.reconciliation', $permissions);
        }

        $technicianResponse = $this->actingAs($technician)->get(route('service-orders.show', $order))->assertOk();
        $this->assertNotContains('warehouse.reconciliation', $technicianResponse->inertiaProps('auth.permissions'));
    }

    public function test_operations_manager_can_see_client_directory_and_individual_amounts(): void
    {
        [, , $order, , , $manager] = $this->makeScenario();

        $response = $this->actingAs($manager)
            ->get(route('service-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_view_financials', true)
            );

        $permissions = $response->inertiaProps('auth.permissions');
        $this->assertContains('clients.index', $permissions);
        $this->assertContains('clients.view_balance', $permissions);
        $this->assertContains('sales.view_sales_amount', $permissions);
        $this->assertContains('collection.show', $permissions);

        $this->actingAs($manager)->get(route('clients.index'))->assertOk();
    }
}
