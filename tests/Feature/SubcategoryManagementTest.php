<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SubcategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_subcategory_can_be_created_for_a_category(): void
    {
        $category = Category::create(['name' => 'Instalación eléctrica']);

        $response = $this->post(route('subcategories.store'), [
            'category_id' => $category->id,
            'name' => 'Conductor DC',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('subcategories', [
            'category_id' => $category->id,
            'name' => 'Conductor DC',
        ]);
    }

    public function test_subcategory_name_is_unique_within_the_same_category(): void
    {
        $category = Category::create(['name' => 'Inversores']);
        Subcategory::create(['category_id' => $category->id, 'name' => 'LUXPOWER']);

        $response = $this->from('/productos/crear')->post(route('subcategories.store'), [
            'category_id' => $category->id,
            'name' => 'LUXPOWER',
        ]);

        $response->assertSessionHasErrors('name');
        $this->assertSame(1, Subcategory::where('name', 'LUXPOWER')->count());
    }

    public function test_subcategory_with_products_can_be_deleted_and_products_lose_subcategory(): void
    {
        $category = Category::create(['name' => 'Baterías']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Litio']);
        $product = Product::create([
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'sku' => 'BAT-LIT-01',
            'name' => 'Batería de litio',
            'purchase_price' => 100,
            'sale_price' => 150,
        ]);

        $response = $this->from('/productos/crear')->delete(route('subcategories.destroy', $subcategory));

        $response->assertRedirect();
        $this->assertDatabaseMissing('subcategories', ['id' => $subcategory->id]);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $category->id,
            'subcategory_id' => null,
        ]);
    }

    public function test_subcategory_products_endpoint_lists_its_products(): void
    {
        $category = Category::create(['name' => 'Baterías']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Litio']);
        $product = Product::create([
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'sku' => 'BAT-LIT-02',
            'name' => 'Batería de litio 48V',
            'purchase_price' => 500,
            'sale_price' => 700,
        ]);
        Product::create([
            'category_id' => $category->id,
            'subcategory_id' => null,
            'sku' => 'BAT-GEN-02',
            'name' => 'Batería genérica',
            'purchase_price' => 100,
            'sale_price' => 150,
        ]);

        $this->getJson(route('subcategories.products', $subcategory))
            ->assertOk()
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.id', $product->id)
            ->assertJsonPath('products.0.name', 'Batería de litio 48V');
    }

    public function test_category_with_products_and_subcategories_can_be_deleted(): void
    {
        $category = Category::create(['name' => 'Baterías']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Litio']);
        $otherCategory = Category::create(['name' => 'Montaje']);

        $categoryProduct = Product::create([
            'category_id' => $category->id,
            'subcategory_id' => null,
            'sku' => 'BAT-CAT-01',
            'name' => 'Batería de categoría',
            'purchase_price' => 100,
            'sale_price' => 150,
        ]);
        $subcategoryProduct = Product::create([
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'sku' => 'BAT-LIT-03',
            'name' => 'Batería de subcategoría',
            'purchase_price' => 200,
            'sale_price' => 300,
        ]);
        $untouchedProduct = Product::create([
            'category_id' => $otherCategory->id,
            'subcategory_id' => null,
            'sku' => 'MON-01',
            'name' => 'Riel',
            'purchase_price' => 10,
            'sale_price' => 20,
        ]);

        $response = $this->delete(route('categories.destroy', $category));

        $response->assertRedirect();
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
        $this->assertDatabaseMissing('subcategories', ['id' => $subcategory->id]);
        $this->assertDatabaseHas('products', [
            'id' => $categoryProduct->id,
            'category_id' => null,
            'subcategory_id' => null,
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $subcategoryProduct->id,
            'category_id' => null,
            'subcategory_id' => null,
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $untouchedProduct->id,
            'category_id' => $otherCategory->id,
        ]);
    }

    public function test_category_products_endpoint_lists_products_from_category_and_subcategories(): void
    {
        $category = Category::create(['name' => 'Baterías']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Litio']);

        $categoryProduct = Product::create([
            'category_id' => $category->id,
            'subcategory_id' => null,
            'sku' => 'BAT-CAT-02',
            'name' => 'Batería genérica',
            'purchase_price' => 100,
            'sale_price' => 150,
        ]);
        $subcategoryProduct = Product::create([
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'sku' => 'BAT-LIT-04',
            'name' => 'Batería de litio',
            'purchase_price' => 200,
            'sale_price' => 300,
        ]);

        $this->getJson(route('categories.products', $category))
            ->assertOk()
            ->assertJsonCount(2, 'products')
            ->assertJsonCount(1, 'subcategories')
            ->assertJsonPath('subcategories.0.id', $subcategory->id)
            ->assertJsonFragment(['id' => $categoryProduct->id])
            ->assertJsonFragment(['id' => $subcategoryProduct->id, 'subcategory' => 'Litio']);
    }

    public function test_empty_subcategory_can_be_deleted(): void
    {
        $category = Category::create(['name' => 'Montaje']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Rieles']);

        $response = $this->delete(route('subcategories.destroy', $subcategory));

        $response->assertRedirect();
        $this->assertDatabaseMissing('subcategories', ['id' => $subcategory->id]);
    }

    public function test_products_index_filters_by_category_and_subcategory(): void
    {
        $user = User::factory()->create();

        $electrical = Category::create(['name' => 'Instalación eléctrica']);
        $batteries = Category::create(['name' => 'Baterías']);

        $conduit = Subcategory::create(['category_id' => $electrical->id, 'name' => 'Conductor DC']);
        $lithium = Subcategory::create(['category_id' => $batteries->id, 'name' => 'Litio']);

        $conduitProduct = Product::create([
            'category_id' => $electrical->id,
            'subcategory_id' => $conduit->id,
            'sku' => 'COND-DC-01',
            'name' => 'Conductor DC 10 AWG',
            'purchase_price' => 10,
            'sale_price' => 20,
        ]);
        Product::create([
            'category_id' => $electrical->id,
            'subcategory_id' => null,
            'sku' => 'ELEC-OTRO-01',
            'name' => 'Taquete',
            'purchase_price' => 1,
            'sale_price' => 2,
        ]);
        Product::create([
            'category_id' => $batteries->id,
            'subcategory_id' => $lithium->id,
            'sku' => 'BAT-LIT-02',
            'name' => 'Batería de litio 48V',
            'purchase_price' => 500,
            'sale_price' => 700,
        ]);

        $this->actingAs($user)
            ->get(route('products.index', ['category_id' => $electrical->id, 'subcategory_id' => $conduit->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Index')
                ->has('products.data', 1)
                ->where('products.data.0.id', $conduitProduct->id)
                ->where('products.data.0.subcategory', 'Conductor DC')
                ->where('products.data.0.attachments', [])
                ->has('categories')
            );

        $this->actingAs($user)
            ->get(route('products.index', ['category_id' => $electrical->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Index')
                ->has('products.data', 2)
            );
    }

    public function test_product_subcategory_can_be_assigned_from_index(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['name' => 'Inversores']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'VICTRON']);
        $product = Product::create([
            'category_id' => $category->id,
            'subcategory_id' => null,
            'sku' => 'INV-VIC-01',
            'name' => 'Inversor Victron',
            'purchase_price' => 1000,
            'sale_price' => 1500,
        ]);

        $response = $this->actingAs($user)->patch(route('products.update_subcategory', $product), [
            'subcategory_id' => $subcategory->id,
        ]);

        $response->assertRedirect();
        $this->assertSame($subcategory->id, $product->fresh()->subcategory_id);
    }

    public function test_product_category_and_subcategory_can_be_updated_from_index(): void
    {
        $user = User::factory()->create();
        $oldCategory = Category::create(['name' => 'Inversores']);
        $newCategory = Category::create(['name' => 'Baterías']);
        $newSubcategory = Subcategory::create(['category_id' => $newCategory->id, 'name' => 'Litio']);

        $product = Product::create([
            'category_id' => $oldCategory->id,
            'subcategory_id' => null,
            'sku' => 'BAT-CAMBIO-01',
            'name' => 'Producto reclasificado',
            'purchase_price' => 100,
            'sale_price' => 150,
        ]);

        $response = $this->actingAs($user)->patch(route('products.update_subcategory', $product), [
            'category_id' => $newCategory->id,
            'subcategory_id' => $newSubcategory->id,
        ]);

        $response->assertRedirect();
        $product->refresh();
        $this->assertSame($newCategory->id, $product->category_id);
        $this->assertSame($newSubcategory->id, $product->subcategory_id);
    }

    public function test_product_cannot_be_assigned_a_subcategory_from_another_category(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['name' => 'Baterías']);
        $otherCategory = Category::create(['name' => 'Montaje']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Litio']);
        $otherSubcategory = Subcategory::create(['category_id' => $otherCategory->id, 'name' => 'Rieles']);
        $product = Product::create([
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'sku' => 'BAT-01',
            'name' => 'Batería',
            'purchase_price' => 100,
            'sale_price' => 150,
        ]);

        $response = $this->actingAs($user)->patch(route('products.update_subcategory', $product), [
            'subcategory_id' => $otherSubcategory->id,
        ]);

        $response->assertSessionHasErrors('subcategory_id');
        $this->assertSame($subcategory->id, $product->fresh()->subcategory_id);
    }
}
