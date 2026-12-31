<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderMaterialLog;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class WarehouseReconciliationController extends Controller
{
    public function index(Request $request)
    {
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;
        
        // Filtro para ver pendientes o historial (por defecto: pendientes)
        $filterStatus = $request->input('status', 'pending');

        // Quitamos la restricción estricta del estatus de la orden para mostrar TODAS.
        $query = ServiceOrder::with([
                'client:id,name',
                'technician:id,name',
                'items' => fn($q) => $q->with(['product.category', 'product.subcategory', 'product.media'])
            ])
            ->where('branch_id', $branchId);

        if ($filterStatus === 'pending') {
            // Buscamos las que NO están conciliadas, que SÍ tengan productos y que 
            // NINGÚN producto esté pendiente de ser reportado (used_quantity = null)
            $query->where('inventory_reconciled', false)
                  ->whereHas('items') 
                  ->whereDoesntHave('items', function ($q) {
                      $q->whereNull('used_quantity'); 
                  });
        } else {
            // Historial de conciliados
            $query->where('inventory_reconciled', true);
        }

        $orders = $query->orderBy('updated_at', 'desc')->paginate(15)->withQueryString();

        // Calcular visualmente los sobrantes/faltantes antes de enviarlos a Vue
        $orders->getCollection()->transform(function ($order) {
            $itemsStatus = $order->items->map(function ($item) {
                $qty = (float) $item->quantity;
                $used = (float) $item->used_quantity;
                $diff = $qty - $used;
                
                $product = $item->product;

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $product?->name ?? 'Producto eliminado',
                    'product_sku' => $product?->sku ?? 'N/A',
                    'product_deleted' => $product === null || $product->trashed(),
                    'description' => $product?->description,
                    'category_id' => $product?->category_id,
                    'category_name' => $product?->category?->name ?? 'Sin Categoría',
                    'subcategory_id' => $product?->subcategory_id,
                    'subcategory_name' => $product?->subcategory?->name,
                    'image_url' => $product ? $product->getFirstMediaUrl('product_images') : '',
                    'attachments' => $product ? $product->getMedia('product_attachments')->map(fn ($media) => [
                        'id' => $media->id,
                        'name' => $media->file_name,
                        'url' => $media->getUrl(),
                        'mime_type' => $media->mime_type,
                        'size' => $media->human_readable_size,
                    ])->values()->all() : [],
                    'assigned' => $qty,
                    'used' => $used,
                    'difference' => $diff,
                    // Si diff > 0 (sobró, se devuelve). Si diff < 0 (faltó, se descuenta extra)
                    'type' => $diff > 0 ? 'sobrante' : ($diff < 0 ? 'faltante' : 'exacto')
                ];
            });

            return [
                'id' => $order->id,
                'status' => $order->status, // <-- Agregamos el estatus
                'client_name' => $order->client->name,
                'technician_name' => $order->technician->name ?? 'Sin Asignar',
                'completion_date' => $order->completion_date ? $order->completion_date->format('d/m/Y H:i') : 'En curso',
                'inventory_reconciled' => $order->inventory_reconciled,
                'notes' => $order->notes,
                'items_reconciliation' => $itemsStatus,
                'has_discrepancies' => $itemsStatus->contains(fn($i) => $i['difference'] !== 0.0)
            ];
        });

        $availableProducts = Product::with(['category:id,name', 'subcategory:id,name', 'media'])
            ->whereNotNull('category_id')
            ->orderBy('name')
            ->get()
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'description' => $product->description,
                    'category_id' => $product->category_id,
                    'subcategory_id' => $product->subcategory_id,
                    'category_name' => $product->category?->name,
                    'subcategory_name' => $product->subcategory?->name,
                    'image_url' => $product->getFirstMediaUrl('product_images'),
                    'attachments' => $product->getMedia('product_attachments')->map(fn ($media) => [
                        'id' => $media->id,
                        'name' => $media->file_name,
                        'url' => $media->getUrl(),
                        'mime_type' => $media->mime_type,
                        'size' => $media->human_readable_size,
                    ])->values()->all(),
                ];
            })
            ->values();

        return Inertia::render('Warehouse/Reconciliations/Index', [
            'orders' => $orders,
            'available_products' => $availableProducts,
            'filterStatus' => $filterStatus
        ]);
    }

    public function approve(Request $request, ServiceOrder $serviceOrder)
    {
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;
        
        abort_if($serviceOrder->branch_id !== $branchId, 403, 'No tienes permiso en esta sucursal.');
        abort_if($serviceOrder->inventory_reconciled, 400, 'Esta orden ya fue conciliada previamente.');

        $validated = $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'nullable|integer',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.used' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($serviceOrder, $validated) {
            $validatedItems = collect($validated['items']);

            // Mapeamos los items existentes por id y los nuevos por product_id.
            $correctedItems = $validatedItems
                ->filter(fn ($item) => ! empty($item['id']))
                ->keyBy('id');

            $newItems = $validatedItems
                ->filter(fn ($item) => empty($item['id']))
                ->values();

            foreach ($serviceOrder->items as $item) {
                // Verificar si el frontend nos mandó una corrección para este item
                if (!$correctedItems->has($item->id)) continue;

                $quantityAssigned = (float) $item->quantity;
                $quantityUsed = (float) $correctedItems[$item->id]['used']; // Usamos el valor corregido por almacén
                $difference = $quantityAssigned - $quantityUsed;

                // 1. Corregimos el historial de la orden con lo que el almacenista validó
                $item->used_quantity = $quantityUsed;
                $item->save();

                // 2. Ajustamos el almacén (Sobrantes o Faltantes)
                if ($item->product && $difference > 0) {
                    InventoryService::addStock(
                        product: $item->product,
                        branchId: $serviceOrder->branch_id,
                        quantity: $difference,
                        reason: 'Devolución',
                        reference: $serviceOrder,
                        notes: "Sobrante conciliado de instalación. Orden #{$serviceOrder->id}"
                    );
                } elseif ($item->product && $difference < 0) {
                    $extraNeeded = abs($difference);
                    InventoryService::removeStock(
                        product: $item->product,
                        branchId: $serviceOrder->branch_id,
                        quantity: $extraNeeded,
                        reason: 'Instalación',
                        reference: $serviceOrder,
                        notes: "Material extra utilizado en instalación. Orden #{$serviceOrder->id}"
                    );
                }
            }

            // Materiales adicionales agregados por almacén durante la conciliación:
            // no estaban asignados a la orden, pero sí se utilizaron en la instalación.
            foreach ($newItems as $newItem) {
                $product = ! empty($newItem['product_id']) ? Product::find($newItem['product_id']) : null;
                $quantityUsed = (float) $newItem['used'];

                if (! $product || $quantityUsed <= 0) {
                    continue;
                }

                $lastOrder = $serviceOrder->items()->max('order') ?? 0;

                $orderItem = $serviceOrder->items()->create([
                    'product_id' => $product->id,
                    'quantity' => 0,
                    'price' => $product->sale_price,
                    'order' => $lastOrder + 1,
                ]);
                $orderItem->used_quantity = $quantityUsed;
                $orderItem->save();

                InventoryService::removeStock(
                    product: $product,
                    branchId: $serviceOrder->branch_id,
                    quantity: $quantityUsed,
                    reason: 'Instalación',
                    reference: $serviceOrder,
                    notes: "Material extra agregado durante la conciliación. Orden #{$serviceOrder->id}"
                );

                ServiceOrderMaterialLog::create([
                    'service_order_id' => $serviceOrder->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'action' => ServiceOrderMaterialLog::ACTION_ADDED,
                    'new_quantity' => $quantityUsed,
                    'new_unit' => 'pieza',
                    'user_id' => Auth::id(),
                    'context' => 'Material agregado durante la conciliación',
                ]);
            }

            // Marcar como conciliado mediante asignación directa para evadir la restricción de $fillable
            $serviceOrder->inventory_reconciled = true;
            $serviceOrder->save();
        });

        return back()->with('success', 'Conciliación aprobada. Inventario ajustado correctamente.');
    }
}