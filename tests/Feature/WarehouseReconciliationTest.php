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
use Tests\TestCase;

class WarehouseReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconciliation_can_add_extra_material_and_adjust_inventory(): void
    {
        $branch = Branch::create(['name' => 'Matriz', 'is_active' => true]);
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $client = Client::create(['branch_id' => $branch->id, 'name' => 'Cliente Conciliación']);
        $category = Category::create(['name' => 'Material eléctrico']);

        $assignedProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Cable asignado',
            'sku' => 'CABLE-1',
            'purchase_price' => 10,
            'sale_price' => 15,
        ]);
        $extraProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Conector extra',
            'sku' => 'CONN-1',
            'purchase_price' => 20,
            'sale_price' => 30,
        ]);

        $assignedProduct->branches()->attach($branch->id, [
            'current_stock' => 10,
            'min_stock_alert' => 1,
            'location_in_warehouse' => 'A',
        ]);
        $extraProduct->branches()->attach($branch->id, [
            'current_stock' => 10,
            'min_stock_alert' => 1,
            'location_in_warehouse' => 'A',
        ]);

        $order = ServiceOrder::create([
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'status' => 'Completado',
            'total_amount' => 1000,
            'inventory_reconciled' => false,
        ]);

        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'product_id' => $assignedProduct->id,
            'quantity' => 5,
            'price' => 15,
            'order' => 1,
        ]);
        $item->used_quantity = 3;
        $item->save();

        $this->actingAs($user)->post(route('warehouse.reconciliations.approve', $order), [
            'items' => [
                ['id' => $item->id, 'product_id' => $assignedProduct->id, 'used' => 4],
                ['id' => null, 'product_id' => $extraProduct->id, 'used' => 2],
            ],
        ])->assertRedirect();

        $order->refresh();
        $this->assertTrue((bool) $order->inventory_reconciled);
        $this->assertSame('4.00', number_format((float) $item->fresh()->used_quantity, 2, '.', ''));

        $extraItem = ServiceOrderItem::where('service_order_id', $order->id)
            ->where('product_id', $extraProduct->id)
            ->firstOrFail();
        $this->assertSame('0.00', number_format((float) $extraItem->quantity, 2, '.', ''));
        $this->assertSame('2.00', number_format((float) $extraItem->used_quantity, 2, '.', ''));

        $this->assertSame(11.0, (float) $assignedProduct->branches()->where('branch_id', $branch->id)->first()->pivot->current_stock);
        $this->assertSame(8.0, (float) $extraProduct->branches()->where('branch_id', $branch->id)->first()->pivot->current_stock);

        $this->assertDatabaseHas('service_order_material_logs', [
            'service_order_id' => $order->id,
            'product_id' => $extraProduct->id,
            'action' => ServiceOrderMaterialLog::ACTION_ADDED,
            'new_quantity' => 2.00,
            'user_id' => $user->id,
        ]);
    }
}
