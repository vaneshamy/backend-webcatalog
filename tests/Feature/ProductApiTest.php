<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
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

    public function test_admin_can_create_product_with_several_images(): void
    {
        $category = Category::factory()->create();

        $response = $this->post('/api/admin/products', [
            'name' => 'Kanal C 75',
            'category_id' => $category->id,
            'price' => '98000',
            'stock' => '10',
            'description' => '',
            'status' => 'draft',
            'images' => [UploadedFile::fake()->image('depan.jpg'), UploadedFile::fake()->image('samping.jpg')],
            'image_order' => ['new:1', 'new:0'],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.slug', 'kanal-c-75')
            ->assertJsonPath('data.price', 98000)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.category.id', $category->id)
            ->assertJsonCount(2, 'data.images');

        $images = Product::first()->images;
        $this->assertSame([0, 1], $images->pluck('position')->all());
        $this->assertSame($images[0]->url(), $response->json('data.image_url'));
        $images->each(fn (ProductImage $image) => Storage::disk('public')->assertExists($image->path));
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
        $this->post('/api/admin/products', [
            ...$this->validInput(),
            'images' => [UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('images.0');
    }

    public function test_image_order_sets_cover_and_removes_unlisted_images(): void
    {
        $product = Product::factory()->create();
        [$first, $second, $third] = [$this->storeImage($product, 0), $this->storeImage($product, 1), $this->storeImage($product, 2)];

        $this->post("/api/admin/products/{$product->id}", [
            '_method' => 'PUT',
            ...$this->validInput($product),
            'images' => [UploadedFile::fake()->image('baru.png')],
            'image_order' => ["id:{$third->id}", 'new:0', "id:{$first->id}"],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.images.0.id', $third->id)
            ->assertJsonPath('data.images.2.id', $first->id)
            ->assertJsonPath('data.image_url', $third->url());

        $this->assertSame([0, 1, 2], $product->images()->pluck('position')->all());
        $this->assertModelMissing($second);
        Storage::disk('public')->assertMissing($second->path);
        Storage::disk('public')->assertExists([$first->path, $third->path]);
    }

    public function test_empty_image_order_removes_all_images(): void
    {
        $product = Product::factory()->create();
        $image = $this->storeImage($product);

        $this->post("/api/admin/products/{$product->id}", [
            '_method' => 'PUT',
            ...$this->validInput($product),
            'status' => 'draft',
            'image_order' => '',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.image_url', null)
            ->assertJsonCount(0, 'data.images');

        Storage::disk('public')->assertMissing($image->path);
    }

    public function test_without_image_order_existing_images_are_kept_and_uploads_appended(): void
    {
        $product = Product::factory()->create();
        $cover = $this->storeImage($product);

        $this->post("/api/admin/products/{$product->id}", [
            '_method' => 'PUT',
            ...$this->validInput($product),
            'images' => [UploadedFile::fake()->image('tambahan.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonCount(2, 'data.images')
            ->assertJsonPath('data.images.0.id', $cover->id);
    }

    public function test_image_order_cannot_use_images_of_another_product(): void
    {
        $product = Product::factory()->create();
        $foreignImage = $this->storeImage(Product::factory()->create());

        $this->post("/api/admin/products/{$product->id}", [
            '_method' => 'PUT',
            ...$this->validInput($product),
            'image_order' => ["id:{$foreignImage->id}"],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image_order');

        $this->assertModelExists($foreignImage);
    }

    public function test_product_cannot_exceed_the_image_limit(): void
    {
        $product = Product::factory()->create();
        foreach (range(0, ProductRequest::MAX_IMAGES - 1) as $position) {
            $this->storeImage($product, $position);
        }

        $this->post("/api/admin/products/{$product->id}", [
            '_method' => 'PUT',
            ...$this->validInput($product),
            'images' => [UploadedFile::fake()->image('lebih.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.images.0', 'Maksimal '.ProductRequest::MAX_IMAGES.' gambar per produk.');

        $this->assertSame(ProductRequest::MAX_IMAGES, $product->images()->count());
    }

    public function test_status_can_be_changed_and_is_reflected_in_catalog(): void
    {
        $product = Product::factory()->create();
        $this->storeImage($product);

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
        $selected->each(fn (Product $product) => $this->storeImage($product));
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

    public function test_product_without_images_cannot_be_published(): void
    {
        $this->post('/api/admin/products', $this->validInput(), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.images.0', Product::PUBLISH_REQUIRES_IMAGE_MESSAGE);

        $product = Product::factory()->published()->create();
        $this->storeImage($product);

        $this->put("/api/admin/products/{$product->id}", [...$this->validInput($product), 'image_order' => []], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.images.0', Product::PUBLISH_REQUIRES_IMAGE_MESSAGE);

        $this->assertSame(1, $product->images()->count());
        $this->assertSame(1, Product::query()->count());
    }

    public function test_product_without_images_cannot_be_published_from_the_table(): void
    {
        $product = Product::factory()->create();

        $this->patchJson("/api/admin/products/{$product->id}/status", ['status' => 'published'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', Product::PUBLISH_REQUIRES_IMAGE_MESSAGE);

        $this->assertSame(ProductStatus::Draft, $product->fresh()->status);
    }

    public function test_bulk_publish_is_rejected_when_a_selected_product_has_no_images(): void
    {
        $withImage = Product::factory()->create();
        $this->storeImage($withImage);
        $withoutImage = Product::factory()->create(['name' => 'Reng 30']);

        $this->patchJson('/api/admin/products/bulk-status', [
            'ids' => [$withImage->id, $withoutImage->id],
            'status' => 'published',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.ids.0', '1 produk belum punya foto sehingga tidak bisa dipublikasikan: Reng 30.');

        $this->assertSame(0, Product::query()->published()->count());

        $this->patchJson('/api/admin/products/bulk-status', ['ids' => [$withoutImage->id], 'status' => 'archived'])
            ->assertOk();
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
        $withImage = Product::factory()->create();
        $path = $this->storeImage($withImage)->path;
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

    public function test_deleting_product_removes_its_images(): void
    {
        $product = Product::factory()->create();
        $paths = [$this->storeImage($product, 0)->path, $this->storeImage($product, 1)->path];

        $this->deleteJson("/api/admin/products/{$product->id}")->assertOk();

        $this->assertModelMissing($product);
        Storage::disk('public')->assertMissing($paths);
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

    /**
     * Field wajib produk yang valid; diisi dari produk bila diberikan (mode ubah).
     *
     * @return array<string, mixed>
     */
    private function validInput(?Product $product = null): array
    {
        return [
            'name' => $product->name ?? 'Produk Uji',
            'category_id' => $product->category_id ?? Category::factory()->create()->id,
            'price' => 5000,
            // Stok hanya dikirim saat membuat produk; saat mengubah, stok lewat mutasi stok.
            ...($product ? [] : ['stock' => 3]),
            'status' => 'published',
        ];
    }

    private function storeImage(Product $product, int $position = 0): ProductImage
    {
        return $product->images()->create([
            'path' => UploadedFile::fake()->image("foto-{$position}.jpg")->store('products', 'public'),
            'position' => $position,
        ]);
    }
}
