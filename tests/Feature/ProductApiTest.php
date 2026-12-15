<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
        Storage::fake('public');
    }

    public function test_admin_can_create_product_with_image(): void
    {
        $category = Category::factory()->create();

        $response = $this->post('/api/admin/products', [
            'name' => 'Kanal C 75',
            'category_id' => $category->id,
            'price' => '98000',
            'stock' => '10',
            'description' => '',
            'status' => 'draft',
            'image' => UploadedFile::fake()->image('kanal.jpg'),
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.slug', 'kanal-c-75')
            ->assertJsonPath('data.price', 98000)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.category.id', $category->id);

        Storage::disk('public')->assertExists(Product::first()->image_path);
    }

    public function test_invalid_product_input_is_rejected(): void
    {
        $this->postJson('/api/admin/products', [
            'name' => '',
            'category_id' => 999,
            'price' => -1,
            'stock' => 1.5,
            'status' => 'hidden',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Nama produk wajib diisi.')
            ->assertJsonPath('errors.category_id.0', 'Kategori tidak valid.')
            ->assertJsonPath('errors.price.0', 'Harga tidak boleh negatif.')
            ->assertJsonPath('errors.stock.0', 'Stok harus berupa bilangan bulat.')
            ->assertJsonPath('errors.status.0', 'Status tidak valid.');
    }

    public function test_non_image_upload_is_rejected(): void
    {
        $category = Category::factory()->create();

        $this->post('/api/admin/products', [
            'name' => 'Produk',
            'category_id' => $category->id,
            'price' => 1000,
            'stock' => 1,
            'status' => 'draft',
            'image' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    public function test_replacing_image_deletes_the_old_file(): void
    {
        $oldPath = UploadedFile::fake()->image('lama.jpg')->store('products', 'public');
        $product = Product::factory()->create(['image_path' => $oldPath]);

        $this->post("/api/admin/products/{$product->id}", [
            '_method' => 'PUT',
            'name' => $product->name,
            'category_id' => $product->category_id,
            'price' => 5000,
            'stock' => 3,
            'status' => 'published',
            'image' => UploadedFile::fake()->image('baru.png'),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($product->fresh()->image_path);
    }

    public function test_status_can_be_changed_and_is_reflected_in_catalog(): void
    {
        $product = Product::factory()->create();

        $this->getJson('/api/catalog/products')->assertJsonCount(0, 'data');

        $this->patchJson("/api/admin/products/{$product->id}/status", ['status' => 'published'])
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->getJson('/api/catalog/products')->assertJsonCount(1, 'data');
    }

    public function test_admin_list_can_filter_by_status_category_and_search(): void
    {
        $category = Category::factory()->create();
        $match = Product::factory()->published()->for($category)->create(['name' => 'Spandek Pasir']);
        Product::factory()->for($category)->create(['name' => 'Spandek Warna']);
        Product::factory()->published()->create(['name' => 'Spandek Transparan']);

        $this->getJson("/api/admin/products?search=spandek&status=published&category_id={$category->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_admin_list_can_be_sorted_by_price_and_stock(): void
    {
        $cheap = Product::factory()->create(['price' => 10000, 'stock' => 50]);
        $expensive = Product::factory()->create(['price' => 90000, 'stock' => 5]);
        $middle = Product::factory()->create(['price' => 50000, 'stock' => 20]);

        $this->getJson('/api/admin/products?sort=price&direction=asc')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$cheap->id, $middle->id, $expensive->id]);

        $this->getJson('/api/admin/products?sort=stock&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$cheap->id, $middle->id, $expensive->id]);
    }

    public function test_unknown_sort_column_falls_back_to_newest_first(): void
    {
        $older = Product::factory()->create(['created_at' => now()->subDay()]);
        $newer = Product::factory()->create();

        $this->getJson('/api/admin/products?sort=password&direction=asc')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$newer->id, $older->id]);
    }

    public function test_status_of_many_products_can_be_changed_at_once(): void
    {
        $selected = Product::factory()->count(2)->create();
        $untouched = Product::factory()->create();

        $this->patchJson('/api/admin/products/bulk-status', [
            'ids' => $selected->modelKeys(),
            'status' => 'published',
        ])
            ->assertOk()
            ->assertJsonPath('updated', 2);

        $this->assertSame(2, Product::query()->published()->count());
        $this->assertSame(ProductStatus::Draft, $untouched->fresh()->status);
    }

    public function test_bulk_actions_validate_selection_and_status(): void
    {
        $this->patchJson('/api/admin/products/bulk-status', ['ids' => [], 'status' => 'sold'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ids', 'status']);

        $this->postJson('/api/admin/products/bulk-delete', ['ids' => [999]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ids.0']);
    }

    public function test_many_products_can_be_deleted_at_once_with_their_images(): void
    {
        $path = UploadedFile::fake()->image('foto.jpg')->store('products', 'public');
        $withImage = Product::factory()->create(['image_path' => $path]);
        $withoutImage = Product::factory()->create();
        $kept = Product::factory()->create();

        $this->postJson('/api/admin/products/bulk-delete', ['ids' => [$withImage->id, $withoutImage->id]])
            ->assertOk()
            ->assertJsonPath('deleted', 2);

        $this->assertModelMissing($withImage);
        $this->assertModelMissing($withoutImage);
        $this->assertModelExists($kept);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_bulk_routes_require_authentication(): void
    {
        $this->app['auth']->forgetGuards();
        $product = Product::factory()->create();

        $this->withHeaders(['Authorization' => ''])
            ->postJson('/api/admin/products/bulk-delete', ['ids' => [$product->id]])
            ->assertUnauthorized();
    }

    public function test_deleting_product_removes_its_image(): void
    {
        $path = UploadedFile::fake()->image('foto.jpg')->store('products', 'public');
        $product = Product::factory()->create(['image_path' => $path]);

        $this->deleteJson("/api/admin/products/{$product->id}")->assertOk();

        $this->assertModelMissing($product);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_dashboard_returns_summary(): void
    {
        Product::factory()->published()->count(2)->create();
        Product::factory()->archived()->create();

        $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.total_products', 3)
            ->assertJsonPath('data.status_counts.'.ProductStatus::Published->value, 2)
            ->assertJsonPath('data.status_counts.'.ProductStatus::Draft->value, 0)
            ->assertJsonPath('data.status_counts.'.ProductStatus::Archived->value, 1)
            ->assertJsonPath('data.total_categories', 3)
            ->assertJsonCount(3, 'data.latest_products');
    }
}
