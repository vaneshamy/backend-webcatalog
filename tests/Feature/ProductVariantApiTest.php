<?php

namespace Tests\Feature;

use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Varian model & warna: pilihan pembeli yang diatur dari form produk (stok & harga tetap per produk).
 */
class ProductVariantApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
        Storage::fake('public');
    }

    public function test_model_variant_links_to_an_uploaded_image_by_gallery_position(): void
    {
        $response = $this->post('/api/admin/products', [
            ...$this->validInput(),
            'images' => [UploadedFile::fake()->image('celeste.jpg'), UploadedFile::fake()->image('fuerte.jpg')],
            'image_order' => ['new:0', 'new:1'],
            'variants' => [
                ['type' => 'color', 'name' => 'Coklat Kayu', 'color_hex' => '#8b5a2b'],
                ['type' => 'model', 'name' => 'Celeste', 'image_index' => '0'],
                ['type' => 'model', 'name' => 'Fuerte', 'image_index' => '1'],
                ['type' => 'model', 'name' => 'Cova', 'image_index' => ''],
            ],
        ], ['Accept' => 'application/json']);

        $images = Product::first()->images;
        $response->assertCreated()->assertJsonPath('data.variants', [
            ['type' => 'model', 'name' => 'Celeste', 'color_hex' => null, 'image_id' => $images[0]->id],
            ['type' => 'model', 'name' => 'Fuerte', 'color_hex' => null, 'image_id' => $images[1]->id],
            ['type' => 'model', 'name' => 'Cova', 'color_hex' => null, 'image_id' => null],
            ['type' => 'color', 'name' => 'Coklat Kayu', 'color_hex' => '#8B5A2B', 'image_id' => null],
        ]);
    }

    public function test_update_replaces_variants_keeps_them_when_omitted_and_clears_them_when_empty(): void
    {
        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->color()->create();

        $this->putJson("/api/admin/products/{$product->id}", [
            ...$this->validInput($product),
            'variants' => [['type' => 'model', 'name' => 'Sentinel']],
        ])->assertOk()->assertJsonCount(1, 'data.variants')->assertJsonPath('data.variants.0.name', 'Sentinel');

        $this->putJson("/api/admin/products/{$product->id}", $this->validInput($product))
            ->assertOk()
            ->assertJsonCount(1, 'data.variants');

        $this->putJson("/api/admin/products/{$product->id}", [...$this->validInput($product), 'variants' => ''])
            ->assertOk()
            ->assertJsonCount(0, 'data.variants');
    }

    public function test_removing_the_linked_image_keeps_the_model_without_photo(): void
    {
        $product = Product::factory()->create();
        $image = ProductImage::factory()->for($product)->create();
        ProductVariant::factory()->for($product)->create(['name' => 'Celeste', 'product_image_id' => $image->id]);

        // Galeri dikosongkan tanpa mengirim ulang varian.
        $this->putJson("/api/admin/products/{$product->id}", [...$this->validInput($product), 'image_order' => ''])
            ->assertOk()
            ->assertJsonPath('data.variants.0.name', 'Celeste')
            ->assertJsonPath('data.variants.0.image_id', null);
    }

    public function test_invalid_variants_are_rejected(): void
    {
        $this->postJson('/api/admin/products', [
            ...$this->validInput(),
            'variants' => [
                ['type' => 'size', 'name' => 'XL'],
                ['type' => 'color', 'name' => 'Merah'],
                ['type' => 'color', 'name' => 'Biru', 'color_hex' => 'blue'],
                ['type' => 'model', 'name' => ''],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'variants.0.type' => 'Jenis varian tidak valid.',
                'variants.1.color_hex' => 'Kode warna wajib diisi.',
                'variants.2.color_hex' => 'Kode warna harus berformat #RRGGBB.',
                'variants.3.name' => 'Nama varian wajib diisi.',
            ]);

        // Nama kembar per jenis & foto di luar galeri dicek setelah aturan dasar lolos.
        $this->postJson('/api/admin/products', [
            ...$this->validInput(),
            'variants' => [
                ['type' => 'model', 'name' => 'Celeste'],
                ['type' => 'model', 'name' => 'celeste'],
                ['type' => 'color', 'name' => 'Celeste', 'color_hex' => '#FFFFFF'],
                ['type' => 'model', 'name' => 'Fuerte', 'image_index' => 0],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'variants.1.name' => 'Nama varian tidak boleh sama.',
                'variants.3.image_index' => 'Foto varian tidak ada di galeri.',
            ])
            ->assertJsonMissingValidationErrors(['variants.2.name']);

        $tooMany = array_map(
            fn (int $index) => ['type' => 'color', 'name' => "Warna {$index}", 'color_hex' => '#000000'],
            range(1, ProductRequest::MAX_VARIANTS_PER_TYPE + 1),
        );
        $this->postJson('/api/admin/products', [...$this->validInput(), 'variants' => $tooMany])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['variants' => 'Maksimal '.ProductRequest::MAX_VARIANTS_PER_TYPE.' varian Warna.']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_catalog_product_detail_includes_variants(): void
    {
        $product = Product::factory()->published()->create();
        ProductVariant::factory()->for($product)->color()->create(['name' => 'Merah Bata', 'color_hex' => '#9B3B2E']);

        $this->getJson("/api/catalog/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.variants.0', ['type' => 'color', 'name' => 'Merah Bata', 'color_hex' => '#9B3B2E', 'image_id' => null]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validInput(?Product $product = null): array
    {
        return [
            'name' => $product->name ?? 'Pintu Ruangan',
            'category_id' => $product->category_id ?? Category::factory()->create()->id,
            'price' => 1500000,
            ...($product ? [] : ['stock' => 5]),
            'status' => 'draft',
        ];
    }
}
