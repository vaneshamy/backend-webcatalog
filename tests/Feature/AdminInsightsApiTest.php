<?php

namespace Tests\Feature;

use App\Enums\StockMovementReason;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * KPI dashboard, notifikasi stok, dan filter daftar produk yang dibuka dari dashboard.
 */
class AdminInsightsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_dashboard_reports_items_needing_attention(): void
    {
        $category = Category::factory()->create();
        $empty = Category::factory()->create(['name' => 'Plafon']);

        $outOfStock = Product::factory()->published()->for($category)->create(['stock' => 0, 'price' => 1000]);
        Product::factory()->published()->for($category)->create(['stock' => Product::LOW_STOCK_THRESHOLD, 'price' => 2000]);
        $healthy = Product::factory()->published()->for($category)->create(['stock' => 50, 'price' => 3000]);
        $healthy->images()->create(['path' => 'products/a.jpg', 'position' => 0]);
        $outOfStock->images()->create(['path' => 'products/b.jpg', 'position' => 0]);
        // Draft dan archived tidak tampil di katalog → tidak dihitung pada stok habis/menipis.
        Product::factory()->for($empty)->create(['stock' => 0, 'created_at' => now()->subDays(8)]);
        Product::factory()->archived()->for($empty)->create(['stock' => 0]);
        Product::factory()->for($category)->create(['stock' => 5]);

        $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.attention.out_of_stock', 1)
            ->assertJsonPath('data.attention.low_stock', 1)
            ->assertJsonMissingPath('data.attention.without_image')
            ->assertJsonPath('data.attention.stale_drafts', 1)
            ->assertJsonPath('data.low_stock_threshold', Product::LOW_STOCK_THRESHOLD)
            ->assertJsonMissingPath('data.inventory_value')
            ->assertJsonMissingPath('data.empty_categories');
    }

    public function test_dashboard_ranks_top_five_products_sold_in_the_last_30_days(): void
    {
        $category = Category::factory()->create(['name' => 'Rangka Atap']);
        $products = Product::factory()->published()->for($category)->count(7)->create(['stock' => 100]);

        $sell = function (Product $product, int $quantity, ?\DateTimeInterface $at = null): void {
            $movement = $product->stockMovements()->create([
                'quantity' => -$quantity,
                'stock_after' => $product->stock - $quantity,
                'reason' => StockMovementReason::SoldViaWhatsapp,
            ]);
            if ($at) {
                $movement->forceFill(['created_at' => $at])->save();
            }
        };

        // Penjualan dijumlahkan per produk.
        $sell($products[0], 3);
        $sell($products[0], 4);
        $sell($products[1], 20);
        $sell($products[2], 5);
        $sell($products[3], 2);
        $sell($products[4], 1);
        $sell($products[5], 6);
        // Di luar 30 hari terakhir → tidak dihitung.
        $sell($products[6], 50, now()->subDays(31));
        // Pengurangan stok selain penjualan → tidak dihitung.
        $products[6]->stockMovements()->create([
            'quantity' => -40,
            'stock_after' => 60,
            'reason' => StockMovementReason::DamagedOrLost,
        ]);

        $response = $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonCount(5, 'data.top_selling')
            ->assertJsonPath('data.top_selling_days', 30)
            ->assertJsonPath('data.top_selling.0.product.category.name', 'Rangka Atap');

        $this->assertSame(
            [[$products[1]->id, 20], [$products[0]->id, 7], [$products[5]->id, 6], [$products[2]->id, 5], [$products[3]->id, 2]],
            collect($response->json('data.top_selling'))->map(fn (array $row) => [$row['product']['id'], $row['sold']])->all(),
        );
    }

    public function test_stock_alerts_list_published_products_running_out(): void
    {
        Product::factory()->published()->create(['name' => 'Reng', 'stock' => 4]);
        Product::factory()->published()->create(['name' => 'Kanal', 'stock' => 0]);
        Product::factory()->published()->create(['stock' => Product::LOW_STOCK_THRESHOLD + 1]);
        Product::factory()->create(['stock' => 0]);

        $this->getJson('/api/admin/stock-alerts')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Kanal')
            ->assertJsonPath('data.1.stock', 4)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.out_of_stock', 1)
            ->assertJsonPath('meta.threshold', Product::LOW_STOCK_THRESHOLD);
    }

    public function test_stock_alerts_require_authentication(): void
    {
        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => ''])->getJson('/api/admin/stock-alerts')->assertUnauthorized();
    }

    public function test_admin_list_can_filter_by_stock_level_and_missing_images(): void
    {
        $empty = Product::factory()->create(['stock' => 0]);
        $low = Product::factory()->create(['stock' => 3]);
        $withImage = Product::factory()->create(['stock' => 40]);
        $withImage->images()->create(['path' => 'products/a.jpg', 'position' => 0]);

        $this->getJson('/api/admin/products?stock=out')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $empty->id);
        $this->getJson('/api/admin/products?stock=low')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $low->id);
        $this->getJson('/api/admin/products?image=none')->assertJsonCount(2, 'data');
    }
}
