<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Client;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductTrashManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeUserWithDeletePermission(): array
    {
        $branch = Branch::create(['name' => 'Matriz Test', 'is_active' => true]);
        $user = User::factory()->create(['branch_id' => $branch->id]);

        $permission = Permission::firstOrCreate(
            ['name' => 'products.delete', 'guard_name' => 'web'],
            ['description' => 'Eliminar productos', 'module' => 'Productos']
        );
        $user->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [$branch, $user->fresh()];
    }

    private function makeProduct(array $overrides = []): Product
    {
        $category = Category::firstOrCreate(['name' => 'Inversores']);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'sku' => 'INV-' . uniqid(),
            'name' => 'Inversor de prueba',
            'purchase_price' => 100,
            'sale_price' => 150,
        ], $overrides));
    }

    public function test_index_can_show_only_deleted_products(): void
    {
        [, $user] = $this->makeUserWithDeletePermission();

        $activeProduct = $this->makeProduct(['sku' => 'ACT-01', 'name' => 'Producto activo']);
        $deletedProduct = $this->makeProduct(['sku' => 'DEL-01', 'name' => 'Producto eliminado']);
        $deletedProduct->delete();

        $this->actingAs($user)
            ->get(route('products.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Index')
                ->has('products.data', 1)
                ->where('products.data.0.id', $activeProduct->id)
                ->where('show_deleted', false)
                ->where('trashed_count', 1)
            );

        $this->actingAs($user)
            ->get(route('products.index', ['deleted' => 1]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Index')
                ->has('products.data', 1)
                ->where('products.data.0.id', $deletedProduct->id)
                ->where('show_deleted', true)
            );
    }

    public function test_deleted_product_can_be_restored(): void
    {
        [, $user] = $this->makeUserWithDeletePermission();

        $product = $this->makeProduct();
        $product->delete();

        $this->actingAs($user)
            ->post(route('products.restore', $product))
            ->assertRedirect();

        $this->assertNotSoftDeleted('products', ['id' => $product->id]);
    }

    public function test_permanent_delete_unlinks_related_history_without_deleting_it(): void
    {
        [$branch, $user] = $this->makeUserWithDeletePermission();

        $product = $this->makeProduct();
        $product->delete();

        $movement = StockMovement::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'type' => 'Ajuste',
            'quantity' => 1,
            'stock_after' => 0,
        ]);

        $this->actingAs($user)
            ->delete(route('products.force_destroy', $product))
            ->assertRedirect();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseHas('stock_movements', [
            'id' => $movement->id,
            'product_id' => null,
        ]);
    }

    public function test_permanent_delete_unlinks_service_order_items_preserving_the_order(): void
    {
        [$branch, $user] = $this->makeUserWithDeletePermission();

        $product = $this->makeProduct();
        $product->delete();

        $client = Client::create([
            'branch_id' => $branch->id,
            'name' => 'Cliente de prueba',
        ]);

        $order = ServiceOrder::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'sales_rep_id' => $user->id,
            'status' => 'Cotización',
        ]);

        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => 150,
            'order' => 1,
        ]);

        $this->actingAs($user)
            ->delete(route('products.force_destroy', $product))
            ->assertRedirect();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseHas('service_order_items', [
            'id' => $item->id,
            'product_id' => null,
            'quantity' => 2,
        ]);
    }

    public function test_deleted_product_without_history_can_be_permanently_deleted(): void
    {
        [$branch, $user] = $this->makeUserWithDeletePermission();

        $product = $this->makeProduct();
        $product->branches()->attach($branch->id, [
            'current_stock' => 0,
            'min_stock_alert' => 1,
            'location_in_warehouse' => 'Recepción',
        ]);
        $product->delete();

        $this->actingAs($user)
            ->delete(route('products.force_destroy', $product))
            ->assertRedirect();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('branch_product', ['product_id' => $product->id]);
    }
}
