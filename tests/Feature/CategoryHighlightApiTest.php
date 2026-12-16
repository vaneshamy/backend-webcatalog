<?php

namespace Tests\Feature;

use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use App\Models\CategoryHighlight;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Keunggulan per kategori diatur dari form kategori admin dan tampil di katalog.
 */
class CategoryHighlightApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_highlights_are_saved_in_the_submitted_order(): void
    {
        $this->postJson('/api/admin/categories', [
            'name' => 'Rangka Atap',
            'highlights' => [
                ['icon' => 'shield', 'title' => 'Anti rayap', 'description' => 'Tidak lapuk.'],
                ['icon' => 'cloud', 'title' => 'Tahan karat', 'description' => ''],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.highlights', [
                ['icon' => 'shield', 'title' => 'Anti rayap', 'description' => 'Tidak lapuk.'],
                ['icon' => 'cloud', 'title' => 'Tahan karat', 'description' => null],
            ]);

        $this->assertSame([0, 1], CategoryHighlight::query()->orderBy('id')->pluck('position')->all());
    }

    public function test_update_replaces_highlights_keeps_them_when_omitted_and_clears_them_when_empty(): void
    {
        $category = Category::factory()->create();
        CategoryHighlight::factory()->for($category)->create(['title' => 'Lama']);

        $this->putJson("/api/admin/categories/{$category->id}", [
            'name' => $category->name,
            'highlights' => [['icon' => 'star', 'title' => 'Baru']],
        ])->assertOk()->assertJsonCount(1, 'data.highlights')->assertJsonPath('data.highlights.0.title', 'Baru');

        $this->putJson("/api/admin/categories/{$category->id}", ['name' => 'Nama baru'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nama baru')
            ->assertJsonCount(1, 'data.highlights');

        $this->putJson("/api/admin/categories/{$category->id}", ['name' => 'Nama baru', 'highlights' => []])
            ->assertOk()
            ->assertJsonCount(0, 'data.highlights');
        $this->assertDatabaseCount('category_highlights', 0);
    }

    public function test_invalid_highlights_are_rejected(): void
    {
        $tooMany = array_fill(0, CategoryRequest::MAX_HIGHLIGHTS + 1, ['icon' => 'star', 'title' => 'x']);

        $this->postJson('/api/admin/categories', ['name' => 'A', 'highlights' => $tooMany])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['highlights' => 'Maksimal '.CategoryRequest::MAX_HIGHLIGHTS.' keunggulan per kategori.']);

        $this->postJson('/api/admin/categories', [
            'name' => 'B',
            'highlights' => [['icon' => 'skull', 'title' => '', 'description' => str_repeat('a', 161)]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'highlights.0.icon' => 'Ikon tidak tersedia.',
                'highlights.0.title' => 'Judul keunggulan wajib diisi.',
                'highlights.0.description' => 'Keterangan maksimal 160 karakter.',
            ]);

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_deleting_a_category_removes_its_highlights(): void
    {
        $category = Category::factory()->create();
        CategoryHighlight::factory()->for($category)->count(2)->create();

        $this->deleteJson("/api/admin/categories/{$category->id}")->assertOk();

        $this->assertDatabaseCount('category_highlights', 0);
    }

    public function test_catalog_shows_highlights_on_categories_and_product_detail(): void
    {
        $category = Category::factory()->create();
        CategoryHighlight::factory()->for($category)->create(['icon' => 'shield', 'title' => 'Anti rayap']);
        $product = Product::factory()->published()->for($category)->create();

        $this->getJson('/api/catalog/categories')
            ->assertOk()
            ->assertJsonPath('data.0.highlights.0.title', 'Anti rayap');

        $this->getJson("/api/catalog/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.category.highlights.0', ['icon' => 'shield', 'title' => 'Anti rayap', 'description' => $category->highlights()->first()->description]);

        // Daftar produk tidak memuat keunggulan kategori (cukup di detail).
        $this->getJson('/api/catalog/products')
            ->assertOk()
            ->assertJsonMissingPath('data.0.category.highlights');
    }
}
