<?php

namespace Tests\Feature;

use App\Enums\StockMovementReason;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StockMovementApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Admin Gudang']);
        Sanctum::actingAs($this->admin);
    }

    public function test_new_product_records_its_initial_stock(): void
    {
        $this->postJson('/api/admin/products', [
            'name' => 'Kanal C 75',
            'category_id' => Category::factory()->create()->id,
            'price' => 98000,
            'stock' => 40,
            'status' => 'draft',
        ])->assertCreated();

        $movement = Product::first()->stockMovements()->sole();
        $this->assertSame(40, $movement->quantity);
        $this->assertSame(40, $movement->stock_after);
        $this->assertSame(StockMovementReason::InitialStock, $movement->reason);
        $this->assertTrue($movement->user->is($this->admin));
    }

    public function test_stock_can_be_increased_and_is_recorded(): void
    {
        $product = Product::factory()->create(['stock' => 5]);

        $this->postJson("/api/admin/products/{$product->id}/stock-movements", [
            'direction' => 'in',
            'quantity' => 20,
            'reason' => 'restock',
            'note' => 'Kiriman pabrik',
        ])
            ->assertCreated()
            ->assertJsonPath('data.quantity', 20)
            ->assertJsonPath('data.stock_after', 25)
            ->assertJsonPath('data.reason_label', 'Restock supplier')
            ->assertJsonPath('data.user.name', 'Admin Gudang')
            ->assertJsonPath('product.stock', 25);

        $this->assertSame(25, $product->fresh()->stock);
    }

    public function test_stock_can_be_decreased_for_damaged_goods(): void
    {
        $product = Product::factory()->create(['stock' => 30]);

        $this->postJson("/api/admin/products/{$product->id}/stock-movements", [
            'direction' => 'out',
            'quantity' => 12,
            'reason' => 'damaged',
        ])->assertCreated()->assertJsonPath('data.quantity', -12);

        $this->assertSame(18, $product->fresh()->stock);
    }

    public function test_stock_cannot_go_below_zero(): void
    {
        $product = Product::factory()->create(['stock' => 3]);

        $this->postJson("/api/admin/products/{$product->id}/stock-movements", [
            'direction' => 'out',
            'quantity' => 4,
            'reason' => 'damaged',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quantity.0', 'Stok tidak cukup. Stok saat ini 3.');

        $this->assertSame(3, $product->fresh()->stock);
        $this->assertSame(1, $product->stockMovements()->count());
    }

    public function test_reason_must_match_the_direction(): void
    {
        $product = Product::factory()->create(['stock' => 10]);

        $this->postJson("/api/admin/products/{$product->id}/stock-movements", [
            'direction' => 'in',
            'quantity' => 2,
            'reason' => 'damaged',
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->postJson("/api/admin/products/{$product->id}/stock-movements", [
            'direction' => 'in',
            'quantity' => 2,
            'reason' => 'initial',
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->postJson("/api/admin/products/{$product->id}/stock-movements", [
            'direction' => 'out',
            'quantity' => 0,
            'reason' => 'opname',
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

        // Penjualan hanya dicatat lewat pesanan agar stok tidak terpotong dua kali.
        $this->postJson("/api/admin/products/{$product->id}/stock-movements", [
            'direction' => 'out',
            'quantity' => 2,
            'reason' => 'sold',
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_history_lists_newest_movement_first(): void
    {
        $product = Product::factory()->create(['stock' => 10]);
        $this->postJson("/api/admin/products/{$product->id}/stock-movements", [
            'direction' => 'out', 'quantity' => 4, 'reason' => 'damaged',
        ])->assertCreated();

        $this->getJson("/api/admin/products/{$product->id}/stock-movements")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.reason', 'damaged')
            ->assertJsonPath('data.0.stock_after', 6)
            ->assertJsonPath('data.1.reason', 'initial')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_product_form_cannot_overwrite_stock(): void
    {
        $product = Product::factory()->create(['stock' => 7]);

        $this->putJson("/api/admin/products/{$product->id}", [
            'name' => $product->name,
            'category_id' => $product->category_id,
            'price' => 1000,
            'stock' => 999,
            'status' => 'draft',
        ])->assertUnprocessable()->assertJsonValidationErrors('stock');

        $this->assertSame(7, $product->fresh()->stock);
    }

    public function test_stock_movements_require_authentication(): void
    {
        $product = Product::factory()->create();
        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => ''])
            ->postJson("/api/admin/products/{$product->id}/stock-movements", [
                'direction' => 'in', 'quantity' => 1, 'reason' => 'restock',
            ])
            ->assertUnauthorized();
    }
}
