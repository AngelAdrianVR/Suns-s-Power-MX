<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Client;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\ServiceOrderMaterialLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ServiceOrderItemQuantityTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_quantity_can_be_edited_and_is_logged(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'service_orders.edit', 'guard_name' => 'web'],
            ['description' => 'Editar órdenes de servicio', 'module' => 'Órdenes de servicio']
        );
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $branch = Branch::create(['name' => 'Matriz', 'is_active' => true]);
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->givePermissionTo($permission);

        $userWithoutPermission = User::factory()->create(['branch_id' => $branch->id]);

        $client = Client::create(['branch_id' => $branch->id, 'name' => 'Cliente Cantidad']);
        $category = Category::create(['name' => 'Material eléctrico']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Cable THW',
            'sku' => 'THW-1',
            'purchase_price' => 10,
            'sale_price' => 15,
        ]);
        $product->branches()->attach($branch->id, [
            'current_stock' => 10,
            'min_stock_alert' => 1,
            'location_in_warehouse' => 'A',
        ]);

        $order = ServiceOrder::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'status' => 'En Proceso',
            'total_amount' => 1000,
        ]);

        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'price' => 15,
            'order' => 1,
        ]);

        $this->actingAs($user)
            ->patch(route('service-orders.update-item-quantity', $item), ['quantity' => 8])
            ->assertRedirect();

        $this->assertSame(8, (int) $item->fresh()->quantity);
        $this->assertSame(7.0, (float) $product->branches()->where('branch_id', $branch->id)->first()->pivot->current_stock);
        $this->assertDatabaseHas('service_order_material_logs', [
            'service_order_id' => $order->id,
            'product_id' => $product->id,
            'action' => ServiceOrderMaterialLog::ACTION_UPDATED,
            'previous_quantity' => 5.00,
            'new_quantity' => 8.00,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->patch(route('service-orders.update-item-quantity', $item), ['quantity' => 3])
            ->assertRedirect();

        $this->assertSame(3, (int) $item->fresh()->quantity);
        $this->assertSame(12.0, (float) $product->branches()->where('branch_id', $branch->id)->first()->pivot->current_stock);
        $this->assertDatabaseHas('service_order_material_logs', [
            'service_order_id' => $order->id,
            'product_id' => $product->id,
            'action' => ServiceOrderMaterialLog::ACTION_UPDATED,
            'previous_quantity' => 8.00,
            'new_quantity' => 3.00,
            'user_id' => $user->id,
        ]);

        $this->actingAs($userWithoutPermission)
            ->patch(route('service-orders.update-item-quantity', $item), ['quantity' => 4])
            ->assertForbidden();
    }
}
