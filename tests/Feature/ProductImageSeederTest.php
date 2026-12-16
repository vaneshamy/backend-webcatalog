<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ProductImageSeeder;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_seeded_product_gets_an_illustration_once(): void
    {
        Storage::fake('public');
        $this->seed([CategorySeeder::class, ProductSeeder::class]);

        $this->seed(ProductImageSeeder::class);
        $this->seed(ProductImageSeeder::class);

        $this->assertSame(0, Product::query()->doesntHave('images')->count());
        $this->assertSame(Product::query()->count(), ProductImage::query()->count());
        Storage::disk('public')->assertExists(ProductImage::query()->pluck('path')->all());
    }

    public function test_products_with_uploaded_images_or_unknown_names_are_left_alone(): void
    {
        Storage::fake('public');
        $uploaded = Product::factory()->create(['name' => 'Kanal C 75 x 0.75 mm']);
        $uploaded->images()->create(['path' => 'products/foto-admin.jpg', 'position' => 0]);
        $unknown = Product::factory()->create(['name' => 'Produk Lain']);

        $this->seed(ProductImageSeeder::class);

        $this->assertSame(['products/foto-admin.jpg'], $uploaded->images()->pluck('path')->all());
        $this->assertSame(0, $unknown->images()->count());
    }
}
