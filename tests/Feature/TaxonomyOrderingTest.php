<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Subcategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TaxonomyOrderingTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_categories_and_subcategories_are_appended_at_the_end(): void
    {
        $first = Category::create(['name' => 'Baterias']);
        $second = Category::create(['name' => 'Inversores']);

        $this->assertSame(1, (int) $first->fresh()->order);
        $this->assertSame(2, (int) $second->fresh()->order);

        $subOne = Subcategory::create(['category_id' => $first->id, 'name' => 'Litio']);
        $subTwo = Subcategory::create(['category_id' => $first->id, 'name' => 'Gel']);

        $this->assertSame(1, (int) $subOne->fresh()->order);
        $this->assertSame(2, (int) $subTwo->fresh()->order);
    }

    public function test_categories_can_be_reordered_and_tree_respects_the_order(): void
    {
        $user = User::factory()->create();

        $batteries = Category::create(['name' => 'Baterias']);
        $inverters = Category::create(['name' => 'Inversores']);
        $mounting = Category::create(['name' => 'Montaje']);

        $response = $this->actingAs($user)->post(route('categories.reorder'), [
            'items' => [
                ['id' => $mounting->id, 'order' => 1],
                ['id' => $batteries->id, 'order' => 2],
                ['id' => $inverters->id, 'order' => 3],
            ],
        ]);

        $response->assertRedirect();
        $this->assertSame(1, (int) $mounting->fresh()->order);
        $this->assertSame(2, (int) $batteries->fresh()->order);
        $this->assertSame(3, (int) $inverters->fresh()->order);

        $this->actingAs($user)
            ->get(route('products.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Index')
                ->where('categories.0.id', $mounting->id)
                ->where('categories.1.id', $batteries->id)
                ->where('categories.2.id', $inverters->id)
            );
    }

    public function test_subcategories_can_be_reordered_and_tree_respects_the_order(): void
    {
        $user = User::factory()->create();

        $category = Category::create(['name' => 'Inversores']);
        $solar = Subcategory::create(['category_id' => $category->id, 'name' => 'Solar']);
        $hybrid = Subcategory::create(['category_id' => $category->id, 'name' => 'Hibrido']);
        $offGrid = Subcategory::create(['category_id' => $category->id, 'name' => 'Off grid']);

        $response = $this->actingAs($user)->post(route('subcategories.reorder'), [
            'category_id' => $category->id,
            'items' => [
                ['id' => $offGrid->id, 'order' => 1],
                ['id' => $solar->id, 'order' => 2],
                ['id' => $hybrid->id, 'order' => 3],
            ],
        ]);

        $response->assertRedirect();
        $this->assertSame(1, (int) $offGrid->fresh()->order);
        $this->assertSame(2, (int) $solar->fresh()->order);
        $this->assertSame(3, (int) $hybrid->fresh()->order);

        $this->actingAs($user)
            ->get(route('products.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Index')
                ->where('categories.0.subcategories.0.id', $offGrid->id)
                ->where('categories.0.subcategories.1.id', $solar->id)
                ->where('categories.0.subcategories.2.id', $hybrid->id)
            );
    }

    public function test_subcategories_from_another_category_cannot_be_reordered(): void
    {
        $category = Category::create(['name' => 'Inversores']);
        $otherCategory = Category::create(['name' => 'Montaje']);
        $foreignSubcategory = Subcategory::create(['category_id' => $otherCategory->id, 'name' => 'Rieles']);

        $response = $this->post(route('subcategories.reorder'), [
            'category_id' => $category->id,
            'items' => [
                ['id' => $foreignSubcategory->id, 'order' => 1],
            ],
        ]);

        $response->assertSessionHasErrors('items.0.id');
    }
}
