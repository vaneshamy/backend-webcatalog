<?php

namespace Tests\Feature;

use App\Enums\StockMovementReason;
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

    public function test_best_sellers_rank_published_products_by_net_sales_then_newest(): void
    {
        $sell = function (Product $product, int $quantity, StockMovementReason $reason = StockMovementReason::SoldViaWhatsapp): void {
            $product->stockMovements()->create([
                'quantity' => $reason === StockMovementReason::OrderCancelled ? $quantity : -$quantity,
                'stock_after' => 0,
                'reason' => $reason,
            ]);
        };

        $top = Product::factory()->published()->create(['created_at' => now()->subDays(5)]);
        $second = Product::factory()->published()->create(['created_at' => now()->subDays(4)]);
        $cancelled = Product::factory()->published()->create(['created_at' => now()->subDays(3)]);
        $newest = Product::factory()->published()->create(['created_at' => now()->subDay()]);
        $draft = Product::factory()->create();

        $sell($top, 30);
        $sell($second, 10);
        // Terjual lalu dibatalkan seluruhnya → dianggap belum terjual.
        $sell($cancelled, 50);
        $sell($cancelled, 50, StockMovementReason::OrderCancelled);
        // Bukan penjualan → tidak dihitung.
        $sell($newest, 99, StockMovementReason::DamagedOrLost);
        $sell($draft, 100);

        $this->getJson('/api/catalog/products/best-sellers')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonMissingPath('data.0.units_sold')
            ->assertJsonPath('data.*.id', [$top->id, $second->id, $newest->id, $cancelled->id]);

        $this->getJson('/api/catalog/products/best-sellers?limit=2')
            ->assertJsonPath('data.*.id', [$top->id, $second->id]);
    }
}
