<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\StockMovementReason;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Support\Chromium;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class OrderApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Admin Toko']);
        Sanctum::actingAs($this->admin);
    }

    public function test_guest_cannot_access_orders(): void
    {
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', '')->getJson('/api/admin/orders')->assertUnauthorized();
    }

    public function test_order_is_created_with_price_snapshot_without_touching_stock(): void
    {
        $kanal = Product::factory()->create(['name' => 'Kanal C 75', 'price' => 98000, 'unit' => 'batang', 'stock' => 50]);
        $reng = Product::factory()->create(['name' => 'Reng 30', 'price' => 45000, 'stock' => 20]);

        $response = $this->postJson('/api/admin/orders', [
            'customer_name' => 'Budi',
            'customer_phone' => '0812-3456-7890',
            'note' => 'Kirim Senin',
            'fulfillment' => 'delivery',
            'shipping_cost' => 150000,
            'shipping_address' => 'Jl. Kenjeran 10, Surabaya',
            'items' => [
                ['product_id' => $kanal->id, 'quantity' => 10],
                ['product_id' => $reng->id, 'quantity' => 4],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'ORD-00001')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.status_label', 'Baru')
            ->assertJsonPath('data.next_statuses', ['confirmed', 'cancelled'])
            ->assertJsonPath('data.items_total', 1160000)
            ->assertJsonPath('data.shipping_cost', 150000)
            ->assertJsonPath('data.fulfillment_label', 'Diantar')
            ->assertJsonPath('data.total', 1310000)
            ->assertJsonPath('data.items.0.product_name', 'Kanal C 75')
            ->assertJsonPath('data.items.0.unit', 'batang')
            ->assertJsonPath('data.items.0.subtotal', 980000)
            ->assertJsonPath('data.user.name', 'Admin Toko');

        // Harga & satuan produk berubah setelahnya tidak mengubah pesanan.
        $kanal->update(['price' => 120000, 'unit' => 'lembar']);
        $this->getJson('/api/admin/orders/1')
            ->assertJsonPath('data.items.0.unit_price', 98000)
            ->assertJsonPath('data.items.0.unit', 'batang');

        $this->assertSame(50, $kanal->fresh()->stock);
        $this->assertSame(20, $reng->fresh()->stock);
    }

    public function test_order_requires_customer_and_valid_items(): void
    {
        $product = Product::factory()->create();

        $this->postJson('/api/admin/orders', ['items' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_name', 'customer_phone', 'fulfillment', 'items']);

        $this->postJson('/api/admin/orders', [
            'customer_name' => 'Budi',
            'customer_phone' => 'bukan nomor',
            'fulfillment' => 'delivery',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
                ['product_id' => $product->id, 'quantity' => 0],
                ['product_id' => 999, 'quantity' => 1],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_phone', 'shipping_cost', 'shipping_address', 'items.0.product_id', 'items.1.quantity', 'items.2.product_id']);

        $this->assertSame(0, Order::count());
    }

    public function test_pickup_orders_have_no_shipping_cost_or_address(): void
    {
        $product = Product::factory()->create(['price' => 20000]);

        $this->postJson('/api/admin/orders', [
            'customer_name' => 'Budi',
            'customer_phone' => '081234567890',
            'fulfillment' => 'pickup',
            'shipping_cost' => 99000,
            'shipping_address' => 'Diabaikan',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.fulfillment', 'pickup')
            ->assertJsonPath('data.fulfillment_label', 'Ambil sendiri')
            ->assertJsonPath('data.shipping_cost', 0)
            ->assertJsonPath('data.shipping_address', null)
            ->assertJsonPath('data.total', 40000);
    }

    public function test_invoice_pdf_shows_items_shipping_and_total(): void
    {
        $order = $this->orderWith(['name' => 'Kanal C 75', 'price' => 98000, 'stock' => 30], 10);
        // 02.18 WIB tanggal 16 = 19.18 UTC tanggal 15; nota memakai tanggal lokal.
        $order->update(['shipping_cost' => 150000, 'shipping_address' => 'Jl. Kenjeran 10', 'created_at' => '2026-12-15 19:18:00']);
        $printed = null;

        $this->mock(Chromium::class, function (MockInterface $mock) use (&$printed): void {
            $mock->shouldReceive('pdfFromHtml')->once()->andReturnUsing(function (string $html) use (&$printed) {
                $printed = $html;

                return '%PDF-1 nota';
            });
        });

        $this->get("/api/admin/orders/{$order->id}/invoice")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload("nota-{$order->code}.pdf");

        foreach ([$order->code, $order->customer_name, '16 Desember 2026', 'Kanal C 75', 'Rp 980.000', 'Rp 150.000', 'Rp 1.130.000', 'Jl. Kenjeran 10'] as $text) {
            $this->assertStringContainsString($text, $printed);
        }
    }

    public function test_invoice_returns_503_when_pdf_cannot_be_printed(): void
    {
        $order = $this->orderWith(['stock' => 30], 1);
        $this->mock(Chromium::class, fn (MockInterface $mock) => $mock->shouldReceive('pdfFromHtml')->andThrow(new RuntimeException('no chrome')));

        $this->getJson("/api/admin/orders/{$order->id}/invoice")
            ->assertStatus(503)
            ->assertJsonPath('message', 'Nota PDF belum bisa dibuat. Silakan coba lagi nanti.');
    }

    public function test_confirming_deducts_stock_and_links_movements_to_the_order(): void
    {
        $order = $this->orderWith(['stock' => 30], 12);
        $product = $order->items->first()->product;

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.items.0.product.stock', 18);

        $movement = $product->stockMovements()->first();
        $this->assertSame(-12, $movement->quantity);
        $this->assertSame(StockMovementReason::SoldViaWhatsapp, $movement->reason);
        $this->assertTrue($movement->order->is($order));
        $this->assertSame('Pesanan ORD-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT), $movement->note);

        $this->getJson("/api/admin/products/{$product->id}/stock-movements")
            ->assertJsonPath('data.0.order.id', $order->id)
            ->assertJsonPath('data.0.order.code', $order->code);
    }

    public function test_confirming_is_all_or_nothing_when_one_item_lacks_stock(): void
    {
        $enough = Product::factory()->create(['stock' => 10]);
        $short = Product::factory()->create(['name' => 'Spandek 0.30', 'stock' => 2]);
        $order = Order::factory()->create();
        OrderItem::factory()->for($order)->for($enough)->create(['quantity' => 5]);
        OrderItem::factory()->for($order)->for($short)->create(['quantity' => 3]);

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Stok "Spandek 0.30" tidak cukup: dipesan 3, tersisa 2.');

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame(10, $enough->fresh()->stock);
        $this->assertSame(1, $enough->stockMovements()->count());
    }

    public function test_cancelling_a_confirmed_order_returns_the_stock(): void
    {
        $order = $this->orderWith(['stock' => 30], 12);
        $product = $order->items->first()->product;
        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'confirmed'])->assertOk();

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.next_statuses', []);

        $this->assertSame(30, $product->fresh()->stock);
        $returned = $product->stockMovements()->first();
        $this->assertSame(12, $returned->quantity);
        $this->assertSame(StockMovementReason::OrderCancelled, $returned->reason);
    }

    public function test_cancelling_a_pending_order_does_not_touch_stock(): void
    {
        $order = $this->orderWith(['stock' => 30], 12);

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'cancelled'])->assertOk();

        $product = $order->items->first()->product;
        $this->assertSame(30, $product->fresh()->stock);
        $this->assertSame(1, $product->stockMovements()->count());
    }

    public function test_status_must_follow_the_order_flow(): void
    {
        $order = $this->orderWith(['stock' => 30], 2);

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'completed'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'confirmed'])->assertOk();
        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'completed'])->assertOk();

        // Selesai adalah status akhir; konfirmasi ulang tidak boleh memotong stok lagi.
        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertUnprocessable();
        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertUnprocessable();
        $this->assertSame(28, $order->items->first()->product->fresh()->stock);
    }

    public function test_only_pending_orders_can_be_edited(): void
    {
        $order = $this->orderWith(['stock' => 30, 'price' => 10000], 2);
        $other = Product::factory()->create(['price' => 25000, 'stock' => 5]);
        $payload = [
            'customer_name' => 'Siti',
            'customer_phone' => '+62 812 0000 1111',
            'fulfillment' => 'pickup',
            'items' => [['product_id' => $other->id, 'quantity' => 3]],
        ];

        $this->putJson("/api/admin/orders/{$order->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.customer_name', 'Siti')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.product_id', $other->id)
            ->assertJsonPath('data.total', 75000);

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'confirmed'])->assertOk();

        $this->putJson("/api/admin/orders/{$order->id}", $payload)->assertConflict();
    }

    public function test_confirming_fails_when_a_product_was_deleted(): void
    {
        $order = $this->orderWith(['name' => 'Bracket L', 'stock' => 30], 2);
        $order->items->first()->product->delete();

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Produk "Bracket L" sudah dihapus. Ubah pesanan terlebih dahulu.');

        $this->getJson("/api/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.product', null)
            ->assertJsonPath('data.items.0.product_name', 'Bracket L');
    }

    public function test_orders_can_be_filtered_by_status_and_searched(): void
    {
        $budi = Order::factory()->create(['customer_name' => 'Budi Santoso']);
        Order::factory()->create(['customer_name' => 'Siti', 'status' => OrderStatus::Cancelled]);
        $third = Order::factory()->create(['customer_name' => 'Andi', 'customer_phone' => '081299990000']);

        $this->getJson('/api/admin/orders')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $third->id);

        $this->getJson('/api/admin/orders?status=cancelled')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_name', 'Siti');

        $this->getJson('/api/admin/orders?search=budi')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $budi->id);

        $this->getJson('/api/admin/orders?search=9999')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $third->id);

        $this->getJson('/api/admin/orders?search='.$budi->code)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $budi->id);
    }

    public function test_cancelled_orders_are_not_counted_as_top_selling(): void
    {
        $kept = $this->orderWith(['stock' => 100], 5);
        $cancelled = $this->orderWith(['stock' => 100], 40);
        foreach ([$kept, $cancelled] as $order) {
            $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'confirmed'])->assertOk();
        }
        $this->patchJson("/api/admin/orders/{$cancelled->id}/status", ['status' => 'cancelled'])->assertOk();

        $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonCount(1, 'data.top_selling')
            ->assertJsonPath('data.top_selling.0.product.id', $kept->items->first()->product_id)
            ->assertJsonPath('data.top_selling.0.sold', 5);
    }

    /**
     * Pesanan Baru berisi satu produk.
     *
     * @param  array<string, mixed>  $productAttributes
     */
    private function orderWith(array $productAttributes, int $quantity): Order
    {
        $product = Product::factory()->create($productAttributes);
        $order = Order::factory()->create();
        OrderItem::factory()->for($order)->for($product)->create(['quantity' => $quantity]);

        return $order->load('items.product');
    }
}
