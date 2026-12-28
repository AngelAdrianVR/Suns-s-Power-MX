<?php

namespace App\Http\Controllers;

use App\Models\Subcategory;
use Illuminate\Http\Request;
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

    public function destroy(Subcategory $subcategory)
    {
        if ($subcategory->products()->withTrashed()->exists()) {
            return back()
                ->with('error', 'No se puede eliminar la subcategoría porque tiene productos asociados.')
                ->withErrors(['subcategory' => 'No se puede eliminar la subcategoría porque tiene productos asociados.']);
        }

        $subcategory->delete();

        return back()->with('success', 'Subcategoría eliminada.');
    }
}
