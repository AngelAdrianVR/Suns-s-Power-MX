<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Client;
use App\Models\PaymentReception;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DashboardStockAlertsAndPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private function makeBranchAndUser(): array
    {
        $branch = Branch::create(['name' => 'Matriz Test', 'is_active' => true]);
        $user = User::factory()->create(['branch_id' => $branch->id]);

        return [$branch, $user];
    }

    public function test_products_with_min_stock_zero_do_not_trigger_low_stock_alerts(): void
    {
        [$branch, $user] = $this->makeBranchAndUser();
        $category = Category::create(['name' => 'Inversores']);

        $noAlertProduct = Product::create([
            'category_id' => $category->id,
            'sku' => 'INV-SIN-ALERTA',
            'name' => 'Inversor sin alerta',
            'purchase_price' => 100,
            'sale_price' => 150,
        ]);
        $noAlertProduct->branches()->attach($branch->id, [
            'current_stock' => 0,
            'min_stock_alert' => 0,
            'location_in_warehouse' => 'N/A',
        ]);

        $alertProduct = Product::create([
            'category_id' => $category->id,
            'sku' => 'INV-CON-ALERTA',
            'name' => 'Inversor con alerta',
            'purchase_price' => 100,
            'sale_price' => 150,
        ]);
        $alertProduct->branches()->attach($branch->id, [
            'current_stock' => 1,
            'min_stock_alert' => 5,
            'location_in_warehouse' => 'N/A',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->has('lowStockProducts', 1)
                ->where('lowStockProducts.0.id', $alertProduct->id)
                ->where('kpis.total_low_stock', 1)
            );
    }

    public function test_soft_deleted_products_are_excluded_from_low_stock_alerts(): void
    {
        [$branch, $user] = $this->makeBranchAndUser();
        $category = Category::create(['name' => 'Baterías']);

        $product = Product::create([
            'category_id' => $category->id,
            'sku' => 'BAT-ELIMINADA',
            'name' => 'Batería eliminada',
            'purchase_price' => 100,
            'sale_price' => 150,
        ]);
        $product->branches()->attach($branch->id, [
            'current_stock' => 0,
            'min_stock_alert' => 5,
            'location_in_warehouse' => 'N/A',
        ]);
        $product->delete();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->has('lowStockProducts', 0)
                ->where('kpis.total_low_stock', 0)
            );
    }

    public function test_dashboard_payment_confirmations_require_permission(): void
    {
        [$branch, $user] = $this->makeBranchAndUser();
        $client = Client::create([
            'branch_id' => $branch->id,
            'name' => 'Cliente Efectivo',
        ]);

        $reception = PaymentReception::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'amount' => 500,
            'method' => 'Efectivo',
            'payment_date' => now()->toDateString(),
            'status' => PaymentReception::STATUS_RECEIVED,
            'received_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->has('paymentReceptions', 0)
            );

        $permission = Permission::firstOrCreate(
            ['name' => 'collection.view_pending_payments', 'guard_name' => 'web'],
            ['description' => 'Ver pagos por confirmar', 'module' => 'Cobranza']
        );
        $user->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user->fresh())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->has('paymentReceptions', 1)
                ->where('paymentReceptions.0.id', $reception->id)
            );
    }
}
