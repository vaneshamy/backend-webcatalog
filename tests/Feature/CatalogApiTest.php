<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_lists_only_published_products(): void
    {
        $published = Product::factory()->published()->create();
        Product::factory()->create();
        Product::factory()->archived()->create();

        $this->getJson('/api/catalog/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_catalog_can_search_and_filter_by_category_slug(): void
    {
        $roof = Category::factory()->create(['name' => 'Rangka Atap']);
        $match = Product::factory()->published()->for($roof)->create(['name' => 'Kanal C 75']);
        Product::factory()->published()->for($roof)->create(['name' => 'Reng 30']);
        Product::factory()->published()->create(['name' => 'Kanal C 100']);

        $this->getJson('/api/catalog/products?search=kanal&category=rangka-atap')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_unpublished_product_detail_returns_not_found(): void
    {
        $draft = Product::factory()->create();
        $published = Product::factory()->published()->create();

        $this->getJson("/api/catalog/products/{$draft->slug}")->assertNotFound();
        $this->getJson("/api/catalog/products/{$published->slug}")
            ->assertOk()
            ->assertJsonPath('data.slug', $published->slug);
    }

    public function test_catalog_categories_count_only_published_products(): void
    {
        $category = Category::factory()->create();
        Product::factory()->published()->for($category)->count(2)->create();
        Product::factory()->for($category)->create();

        $this->getJson('/api/catalog/categories')
            ->assertOk()
            ->assertJsonPath('data.0.products_count', 2);
    }
}
