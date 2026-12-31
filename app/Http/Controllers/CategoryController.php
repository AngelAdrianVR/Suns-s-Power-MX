<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index()
    {
        // Generalmente no se usa si solo es para select
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories,name'
        ]);

        Category::create($validated);

        // Retornamos back() para que Inertia recargue los props (la lista de categorías)
        // sin recargar toda la página.
        return back()->with('success', 'Categoría creada exitosamente.');
    }

    public function show(Category $category)
    {
        //
    }

    public function edit(Category $category)
    {
        //
    }

    public function update(Request $request, Category $category)
    {
        //
    }

    public function reorder(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'items.*.order' => ['required', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['items'] as $item) {
                Category::whereKey($item['id'])->update(['order' => $item['order']]);
            }
        });

        return back()->with('success', 'Orden de categorías actualizado.');
    }

    /**
     * Productos que quedarían sin categoría al eliminar la categoría (incluye los
     * de sus subcategorías), para mostrarlos en el modal de confirmación.
     */
    public function products(Category $category)
    {
        $subcategories = $category->subcategories()->orderBy('order')->orderBy('name')->get(['id', 'name']);
        $subcategoryIds = $subcategories->pluck('id');

        $products = Product::query()
            ->where(function ($query) use ($category, $subcategoryIds) {
                $query->where('category_id', $category->id)
                    ->orWhereIn('subcategory_id', $subcategoryIds);
            })
            ->with('subcategory:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'subcategory_id'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'subcategory' => $product->subcategory?->name,
            ])
            ->values();

        return response()->json([
            'products' => $products,
            'subcategories' => $subcategories->map(fn ($subcategory) => [
                'id' => $subcategory->id,
                'name' => $subcategory->name,
            ])->values(),
        ]);
    }

    public function destroy(Category $category)
    {
        DB::transaction(function () use ($category) {
            $subcategoryIds = $category->subcategories()->pluck('id');

            Product::withTrashed()
                ->where(function ($query) use ($category, $subcategoryIds) {
                    $query->where('category_id', $category->id)
                        ->orWhereIn('subcategory_id', $subcategoryIds);
                })
                ->update([
                    'category_id' => null,
                    'subcategory_id' => null,
                ]);

            $category->subcategories()->delete();
            $category->delete();
        });

        return back()->with('success', 'Categoría eliminada.');
    }
}