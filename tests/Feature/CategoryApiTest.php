<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CategoryApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_admin_can_create_category_with_generated_slug(): void
    {
        $this->postJson('/api/admin/categories', ['name' => 'Genteng Metal', 'description' => null])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'genteng-metal')
            ->assertJsonPath('data.products_count', 0);
    }

    public function test_category_name_is_required_and_unique(): void
    {
        Category::factory()->create(['name' => 'Reng']);

        $this->postJson('/api/admin/categories', ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Nama kategori wajib diisi.');

        $this->postJson('/api/admin/categories', ['name' => 'Reng'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Nama kategori sudah digunakan.');
    }

    public function test_category_can_keep_its_own_name_when_updated(): void
    {
        $category = Category::factory()->create(['name' => 'Reng']);

        $this->putJson("/api/admin/categories/{$category->id}", ['name' => 'Reng', 'description' => 'Baru'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Baru');
    }

    public function test_category_detail_includes_highlights_and_product_counts_per_status(): void
    {
        $category = Category::factory()->create();
        $category->highlights()->create(['icon' => 'shield', 'title' => 'Anti karat', 'description' => null, 'position' => 0]);
        Product::factory()->for($category)->count(2)->create(['status' => ProductStatus::Published]);
        Product::factory()->for($category)->create(['status' => ProductStatus::Draft]);
        Product::factory()->create(['status' => ProductStatus::Archived]);

        $this->getJson("/api/admin/categories/{$category->id}")
            ->assertOk()
            ->assertJsonPath('data.products_count', 3)
            ->assertJsonPath('data.highlights.0.title', 'Anti karat')
            ->assertJsonPath('meta.status_counts', ['draft' => 1, 'published' => 2, 'archived' => 0]);
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $category = Category::factory()->create();
        Product::factory()->for($category)->create();

        $this->deleteJson("/api/admin/categories/{$category->id}")->assertConflict();

        $this->assertModelExists($category);
    }

    public function test_empty_category_can_be_deleted(): void
    {
        $category = Category::factory()->create();

        $this->deleteJson("/api/admin/categories/{$category->id}")->assertOk();

        $this->assertModelMissing($category);
    }
}
