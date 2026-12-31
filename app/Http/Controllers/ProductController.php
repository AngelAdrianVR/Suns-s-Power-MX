<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Models\ServiceDocumentationAttachment;
use App\Models\ServiceOrderBreakdownItem;
use App\Models\ServiceOrderItem;
use App\Models\ServiceOrderMaterialLog;
use App\Models\StockMovement;
use App\Models\Subcategory;
use App\Services\InventoryService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Carbon\Carbon;

class ProductController extends Controller
{
    private function categoryTree()
    {
        return Category::with(['subcategories' => fn($query) => $query->orderBy('order')->orderBy('name')])
            ->select('id', 'name')
            ->orderBy('order')
            ->orderBy('name')
            ->get()
            ->map(function ($category) {
                return [
                    'id' => $category->id,
                    'name' => $category->name,
                    'subcategories' => $category->subcategories
                        ->map(fn($subcategory) => ['id' => $subcategory->id, 'name' => $subcategory->name])
                        ->values(),
                ];
            })
            ->values();
    }

    /**
     * Muestra el listado de productos con stock de la sucursal SELECCIONADA.
     */
    public function index(Request $request)
    {
        $filters = $request->only(['search', 'category_id', 'subcategory_id']);
        $search = $filters['search'] ?? null;
        $categoryId = $filters['category_id'] ?? null;
        $subcategoryId = $filters['subcategory_id'] ?? null;
        $onlyDeleted = $request->boolean('deleted');
        
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;

        $productsQuery = Product::query();
        if ($onlyDeleted) {
            $productsQuery->onlyTrashed();
        }

        $products = $productsQuery->with(['category', 'subcategory', 'media'])
            ->with(['branches' => function ($query) use ($branchId) {
                $query->where('branches.id', $branchId);
            }])
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('sku', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($categoryId, fn($query, $categoryId) => $query->where('category_id', $categoryId))
            ->when($subcategoryId, fn($query, $subcategoryId) => $query->where('subcategory_id', $subcategoryId))
            ->orderBy('created_at', 'desc')
            ->paginate(30)
            ->withQueryString()
            ->through(function ($product) {
                $branchData = $product->branches->first()?->pivot;
                return [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'description' => $product->description,
                    'purchase_price' => $product->purchase_price,
                    'sale_price' => $product->sale_price,
                    'category_id' => $product->category_id,
                    'subcategory_id' => $product->subcategory_id,
                    'category' => $product->category ? $product->category->name : 'Sin Categoría',
                    'subcategory' => $product->subcategory ? $product->subcategory->name : null,
                    'image_url' => $product->getFirstMediaUrl('product_images'),
                    'attachments' => $product->getMedia('product_attachments')->map(function ($media) {
                        return [
                            'id' => $media->id,
                            'name' => $media->file_name,
                            'url' => $media->getUrl(),
                            'mime_type' => $media->mime_type,
                            'size' => $media->human_readable_size,
                        ];
                    })->values(),
                    'stock' => $branchData ? (float) $branchData->current_stock : 0,
                    'min_stock' => $branchData ? (float) $branchData->min_stock_alert : 0,
                    'location' => $branchData ? $branchData->location_in_warehouse : 'No asignado',
                    'deleted_at' => $product->deleted_at?->format('d/m/Y H:i'),
                ];
            });

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => $filters,
            'categories' => $this->categoryTree(),
            'show_deleted' => $onlyDeleted,
            'trashed_count' => Product::onlyTrashed()->count(),
        ]);
    }

    public function create()
    {
        $categories = $this->categoryTree();
        return Inertia::render('Products/Create', [
            'categories' => $categories
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'required|string|max:100|unique:products,sku',
            'category_id' => 'required|exists:categories,id',
            'subcategory_id' => [
                'nullable',
                Rule::exists('subcategories', 'id')->where(fn($query) => $query->where('category_id', $request->input('category_id'))),
            ],
            'purchase_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'image' => 'nullable|image|max:5120', // Validación imagen principal
            'attachments.*' => 'nullable|file|max:10240', // Validación archivos múltiples (10MB max por archivo)
            'initial_stock' => 'nullable|integer|min:0',
            'min_stock_alert' => 'nullable|integer|min:0',
            'location' => 'nullable|string|max:255', 
        ]);

        $product = Product::create([
            'name' => $validated['name'],
            'sku' => $validated['sku'],
            'category_id' => $validated['category_id'],
            'subcategory_id' => $validated['subcategory_id'] ?? null,
            'purchase_price' => $validated['purchase_price'],
            'sale_price' => $validated['sale_price'],
            'description' => $validated['description'] ?? null,
        ]);

        // Procesar Imagen Principal
        if ($request->hasFile('image')) {
            $product->addMediaFromRequest('image')->toMediaCollection('product_images');
        }

        // Procesar Archivos Adjuntos Múltiples
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $product->addMedia($file)->toMediaCollection('product_attachments');
            }
        }

        $initialStock = $request->input('initial_stock', 0);
        $minStock = $request->input('min_stock_alert');
        $location = $request->input('location', 'Recepción'); 
        
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;
        
        if ($branchId) {
            $product->branches()->attach($branchId, [
                'current_stock' => 0, 
                'min_stock_alert' => $minStock,
                'location_in_warehouse' => $location
            ]);

            if ($initialStock > 0) {
                InventoryService::addStock(
                    product: $product,
                    branchId: $branchId,
                    quantity: $initialStock,
                    reason: 'initial_inventory',
                    notes: 'Inventario inicial al crear producto'
                );
            }
        }

        return redirect()->route('products.show', $product)->with('success', 'Producto creado exitosamente.');
    }

    /**
     * Muestra el detalle del producto.
     * MODIFICADO: Ahora incluye la colección de archivos adjuntos.
     */
    public function show(Product $product)
    {
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;

        // Cargar relaciones del producto
        $product->load(['category', 'subcategory', 'media', 'branches' => function ($q) use ($branchId) {
            $q->where('branches.id', $branchId);
        }]);

        $branchData = $product->branches->first()?->pivot;
        
        // Fecha actual para la carga inicial
        $now = Carbon::now();

        // Obtenemos los movimientos solo del mes actual
        $initialMovements = $this->fetchMovements($product, $branchId, $now->month, $now->year);

        return Inertia::render('Products/Show', [
            'product' => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'description' => $product->description,
                'sale_price' => $product->sale_price,
                'purchase_price' => $product->purchase_price, 
                'category' => $product->category ? $product->category->name : 'Sin Categoría',
                'subcategory' => $product->subcategory ? $product->subcategory->name : null,
                'image_url' => $product->getFirstMediaUrl('product_images'),
                // Mapeamos los archivos adjuntos para la vista
                'attachments' => $product->getMedia('product_attachments')->map(function($media) {
                    return [
                        'id' => $media->id,
                        'name' => $media->file_name,
                        'url' => $media->getUrl(),
                        'mime_type' => $media->mime_type,
                        'size' => $media->human_readable_size,
                    ];
                }),
                'stock' => $branchData ? $branchData->current_stock : 0,
                'location' => $branchData ? $branchData->location_in_warehouse : 'No asignado',
                'min_stock' => $branchData ? $branchData->min_stock_alert : 1,
            ],
            // Enviamos solo los movimientos del mes actual y la fecha de referencia
            'initial_movements' => $initialMovements,
            'server_date' => $now->timestamp * 1000 // Timestamp JS friendly
        ]);
    }

    /**
     * NUEVO MÉTODO: API endpoint para obtener historial por mes y año.
     */
    public function getHistory(Request $request, Product $product)
    {
        $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:2000',
        ]);

        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;
        
        $movements = $this->fetchMovements(
            $product, 
            $branchId, 
            $request->month, 
            $request->year
        );

        return response()->json($movements);
    }

    /**
     * Helper privado para reutilizar la consulta de movimientos.
     */
    private function fetchMovements($product, $branchId, $month, $year)
    {
        return $product->stockMovements()
            ->where('branch_id', $branchId)
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->with(['user:id,name', 'reference'])
            ->latest()
            ->get()
            ->map(function($m) {
                return [
                    'id' => $m->id,
                    'date' => $m->created_at->format('d/m/Y H:i'),
                    'type' => $m->type, // 'entry', 'exit', 'adjustment'
                    'quantity' => $m->quantity,
                    'stock_after' => $m->stock_after,
                    'user_name' => $m->user?->name ?? 'Sistema',
                    'notes' => $m->notes,
                    'reference_text' => $this->getReferenceLabel($m->reference), 
                ];
            });
    }

    // Helper privado
    private function getReferenceLabel($reference)
    {
        if (!$reference) return 'Ajuste Manual';
        return match (class_basename($reference)) {
            'PurchaseOrder' => 'Orden Compra #' . $reference->id,
            'ServiceOrder' => 'Instalación #' . $reference->id,
            'Ticket' => 'Ticket #' . $reference->id,
            default => class_basename($reference) . ' #' . $reference->id,
        };
    }

    public function edit(Product $product)
    {
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;
        $categories = $this->categoryTree();

        $product->load(['media', 'branches' => function ($q) use ($branchId) {
            $q->where('branches.id', $branchId);
        }]);

        $branchData = $product->branches->first()?->pivot;

        return Inertia::render('Products/Edit', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'category_id' => $product->category_id,
                'subcategory_id' => $product->subcategory_id,
                'description' => $product->description,
                'purchase_price' => $product->purchase_price,
                'sale_price' => $product->sale_price,
                'image_url' => $product->getFirstMediaUrl('product_images'),
                // Incluimos archivos existentes para mostrarlos en la edición
                'attachments' => $product->getMedia('product_attachments')->map(function($media) {
                    return [
                        'id' => $media->id,
                        'name' => $media->file_name,
                        'url' => $media->getUrl(),
                        'size' => $media->human_readable_size,
                    ];
                }),
                'current_stock' => $branchData ? $branchData->current_stock : 0,
                'location' => $branchData ? $branchData->location_in_warehouse : '',
                'min_stock_alert' => $branchData ? $branchData->min_stock_alert : 5, 
            ],
            'categories' => $categories
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'required|string|max:100|unique:products,sku,' . $product->id,
            'category_id' => 'required|exists:categories,id',
            'subcategory_id' => [
                'nullable',
                Rule::exists('subcategories', 'id')->where(fn($query) => $query->where('category_id', $request->input('category_id'))),
            ],
            'purchase_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'image' => 'nullable|image|max:5120',
            'attachments.*' => 'nullable|file|max:10240',
            'current_stock' => 'nullable|integer|min:0',
            'min_stock_alert' => 'nullable|integer|min:0',
            'location' => 'nullable|string|max:255',
        ]);

        // 1. Actualizar datos generales del producto
        $product->update([
            'name' => $validated['name'],
            'sku' => $validated['sku'],
            'category_id' => $validated['category_id'],
            'subcategory_id' => $validated['subcategory_id'] ?? null,
            'purchase_price' => $validated['purchase_price'],
            'sale_price' => $validated['sale_price'],
            'description' => $validated['description'] ?? null,
            // Si tu base de datos tiene min_stock_alert en la tabla products, déjalo aquí.
            // Si solo existe en la tabla pivote, puedes quitar esta línea.
            'min_stock_alert' => $validated['min_stock_alert'], 
        ]);

        // 2. Procesar imágenes
        if ($request->hasFile('image')) {
            $product->clearMediaCollection('product_images');
            $product->addMediaFromRequest('image')->toMediaCollection('product_images');
        }

        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $product->addMedia($file)->toMediaCollection('product_attachments');
            }
        }

        // 3. Actualizar datos específicos de la Sucursal (Pivote)
        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;
        
        if ($branchId) {
            $newStock = $request->input('current_stock');
            $location = $request->input('location');
            $minStock = $request->input('min_stock_alert'); // <-- CORRECCIÓN: Capturar el valor
            
            $pivotData = [];
            
            // Agregar al array de actualización si no son nulos
            if (!is_null($newStock)) $pivotData['current_stock'] = $newStock;
            if (!is_null($location)) $pivotData['location_in_warehouse'] = $location;
            if (!is_null($minStock)) $pivotData['min_stock_alert'] = $minStock; // <-- CORRECCIÓN: Agregarlo al sync

            if (!empty($pivotData)) {
                // Usamos syncWithoutDetaching para actualizar solo los campos especificados
                // sin borrar la relación existente.
                $product->branches()->syncWithoutDetaching([
                    $branchId => $pivotData
                ]);
            }
        }

        return redirect()->route('products.show', $product)->with('success', 'Producto actualizado correctamente.');
    }

    public function destroy(Product $product)
    {
        $product->delete();
        return redirect()->back()->with('success', 'Producto eliminado.');
    }

    public function restore(Product $product)
    {
        abort_unless(Auth::user()->can('products.delete'), 403);

        if (! $product->trashed()) {
            return redirect()->back()->with('success', 'El producto ya está activo.');
        }

        $product->restore();

        return redirect()->back()->with('success', 'Producto restaurado correctamente.');
    }

    public function forceDestroy(Product $product)
    {
        abort_unless(Auth::user()->can('products.delete'), 403);

        if (! $product->trashed()) {
            throw ValidationException::withMessages([
                'delete' => 'Solo se pueden eliminar definitivamente los productos que están en la papelera.',
            ]);
        }

        $productId = $product->id;

        try {
            DB::transaction(function () use ($product, $productId) {
                // Se desvinculan las referencias históricas sin borrar las órdenes,
                // movimientos ni despieces que las contienen.
                ServiceOrderItem::where('product_id', $productId)->update(['product_id' => null]);
                PurchaseOrderItem::where('product_id', $productId)->update(['product_id' => null]);
                StockMovement::where('product_id', $productId)->update(['product_id' => null]);
                ServiceOrderBreakdownItem::where('product_id', $productId)->update(['product_id' => null]);
                ServiceOrderMaterialLog::where('product_id', $productId)->update(['product_id' => null]);

                // Se desvinculan explícitamente las relaciones de configuración para
                // no depender de eliminaciones en cascada de la base de datos.
                $product->branches()->detach();
                $product->suppliers()->detach();
                $product->systemTypes()->detach();

                $mediaItems = $product->getMedia('product_images')
                    ->merge($product->getMedia('product_attachments'));
                $referencedMediaIds = ServiceDocumentationAttachment::whereIn('media_id', $mediaItems->pluck('id'))
                    ->pluck('media_id')
                    ->all();

                foreach ($mediaItems as $mediaItem) {
                    if (! in_array($mediaItem->id, $referencedMediaIds, true)) {
                        $mediaItem->delete();
                    }
                }

                $product->forceDelete();
            });
        } catch (QueryException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'delete' => 'No se pudo eliminar definitivamente el producto porque ocurrió un error al desvincular sus registros relacionados.',
            ]);
        }

        return redirect()->back()->with('success', 'Producto eliminado definitivamente.');
    }

    public function updateSubcategory(Request $request, Product $product)
    {
        $categoryId = $request->input('category_id', $product->category_id);

        $validated = $request->validate([
            'category_id' => 'sometimes|required|exists:categories,id',
            'subcategory_id' => [
                'nullable',
                Rule::exists('subcategories', 'id')->where(fn($query) => $query->where('category_id', $categoryId)),
            ],
        ]);

        $product->update([
            'category_id' => $validated['category_id'] ?? $product->category_id,
            'subcategory_id' => $validated['subcategory_id'] ?? null,
        ]);

        return back()->with('success', 'Categoría y subcategoría actualizadas correctamente.');
    }

    public function organizeData(Request $request)
    {
        abort_unless(Auth::user()->can('products.edit'), 403);

        $products = Product::with(['category:id,name', 'subcategory:id,name', 'media'])
            ->orderBy('name')
            ->get()
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'category_id' => $product->category_id,
                    'subcategory_id' => $product->subcategory_id,
                    'category_name' => $product->category?->name ?? 'Sin categoría',
                    'subcategory_name' => $product->subcategory?->name,
                    'image_url' => $product->getFirstMediaUrl('product_images'),
                ];
            })
            ->values();

        return response()->json(['products' => $products]);
    }

    public function organizeAssign(Request $request)
    {
        abort_unless(Auth::user()->can('products.edit'), 403);

        $validated = $request->validate([
            'product_ids' => 'required|array|min:1',
            'product_ids.*' => 'required|exists:products,id',
            'category_id' => 'required|exists:categories,id',
            'subcategory_id' => [
                'nullable',
                Rule::exists('subcategories', 'id')->where(fn($query) => $query->where('category_id', $request->input('category_id'))),
            ],
        ]);

        $category = Category::findOrFail($validated['category_id']);
        $subcategory = !empty($validated['subcategory_id'])
            ? Subcategory::findOrFail($validated['subcategory_id'])
            : null;

        Product::whereIn('id', $validated['product_ids'])->update([
            'category_id' => $category->id,
            'subcategory_id' => $subcategory?->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Productos organizados correctamente.',
            'category' => ['id' => $category->id, 'name' => $category->name],
            'subcategory' => $subcategory ? ['id' => $subcategory->id, 'name' => $subcategory->name] : null,
        ]);
    }

    public function search(Request $request)
    {
        $query = $request->input('query');
        
        // Si hay query, busca por nombre o sku. Si no, solo trae los últimos 10.
        $products = Product::when($query, function($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                ->orWhere('sku', 'like', "%{$query}%");
            })
            ->limit(10)
            ->get()
            ->map(function ($product) {
                return [
                    'value' => $product->id,    
                    'label' => $product->name, 
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'image_url' => $product->getFirstMediaUrl('product_images'),
                ];
            });

        return response()->json($products);
    }   

    public function adjustStock(Request $request, Product $product)
    {
        $validated = $request->validate([
            'current_stock' => 'required|numeric|min:0',
            'adjustment_note' => 'required|string|max:500', 
        ]);

        $branchId = session('current_branch_id') ?? Auth::user()->branch_id;

        if (!$branchId) {
            return back()->withErrors(['error' => 'No se ha detectado una sucursal activa.']);
        }

        InventoryService::adjustStock(
            product: $product,
            branchId: $branchId,
            newRealStock: $validated['current_stock'],
            notes: $validated['adjustment_note']
        );

        return back()->with('success', 'Inventario ajustado y registrado en el historial.');
    }
}