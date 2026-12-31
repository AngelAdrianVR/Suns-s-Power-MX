<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Subcategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubcategoryController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('subcategories', 'name')->where('category_id', $request->input('category_id')),
            ],
        ]);

        Subcategory::create($validated);

        return back()->with('success', 'Subcategoría creada exitosamente.');
    }

    public function reorder(Request $request)
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'items' => 'required|array|min:1',
            'items.*.id' => [
                'required',
                'integer',
                Rule::exists('subcategories', 'id')
                    ->where(fn ($query) => $query->where('category_id', $request->input('category_id'))),
            ],
            'items.*.order' => ['required', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['items'] as $item) {
                Subcategory::whereKey($item['id'])->update(['order' => $item['order']]);
            }
        });

        return back()->with('success', 'Orden de subcategorías actualizado.');
    }

    /**
     * Productos que quedarían sin subcategoría al eliminarla, para mostrarlos
     * en el modal de confirmación.
     */
    public function products(Subcategory $subcategory)
    {
        $products = $subcategory->products()
            ->orderBy('name')
            ->get(['id', 'name', 'sku'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
            ])
            ->values();

        return response()->json(['products' => $products]);
    }

    public function destroy(Subcategory $subcategory)
    {
        DB::transaction(function () use ($subcategory) {
            Product::withTrashed()
                ->where('subcategory_id', $subcategory->id)
                ->update(['subcategory_id' => null]);

            $subcategory->delete();
        });

        return back()->with('success', 'Subcategoría eliminada.');
    }
}
