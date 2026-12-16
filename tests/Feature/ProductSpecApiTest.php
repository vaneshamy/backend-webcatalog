<?php

namespace Tests\Feature;

use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Spesifikasi produk (label + nilai) diatur dari form produk admin dan tampil di katalog.
 */
class ProductSpecApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_specs_are_saved_in_the_submitted_order(): void
    {
        $response = $this->post('/api/admin/products', [
            ...$this->validInput(),
            // Bentuk multipart: boolean dikirim sebagai "1"/"0".
            'specs' => [
                ['label' => 'Ketebalan', 'value' => '0.75 mm', 'is_key' => '1'],
                ['label' => 'Panjang', 'value' => '6 m', 'is_key' => '0'],
                ['label' => 'Lapisan', 'value' => 'Zinc-Aluminium'],
            ],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.specs', [
                ['label' => 'Ketebalan', 'value' => '0.75 mm', 'is_key' => true],
                ['label' => 'Panjang', 'value' => '6 m', 'is_key' => false],
                ['label' => 'Lapisan', 'value' => 'Zinc-Aluminium', 'is_key' => false],
            ]);

        $this->assertSame([0, 1, 2], ProductSpec::query()->orderBy('id')->pluck('position')->all());
    }

    public function test_update_replaces_specs_keeps_them_when_omitted_and_clears_them_when_empty(): void
    {
        $product = Product::factory()->create();
        ProductSpec::factory()->for($product)->create(['label' => 'Lama', 'value' => '1']);

        $this->putJson("/api/admin/products/{$product->id}", [
            ...$this->validInput($product),
            'specs' => [['label' => 'Baru', 'value' => '2', 'is_key' => true]],
        ])->assertOk()->assertJsonPath('data.specs.0.label', 'Baru')->assertJsonCount(1, 'data.specs');

        // Tanpa field specs: spesifikasi tidak disentuh.
        $this->putJson("/api/admin/products/{$product->id}", $this->validInput($product))
            ->assertOk()
            ->assertJsonCount(1, 'data.specs');

        // specs kosong (FormData mengirim string kosong) menghapus semuanya.
        $this->putJson("/api/admin/products/{$product->id}", [...$this->validInput($product), 'specs' => ''])
            ->assertOk()
            ->assertJsonCount(0, 'data.specs');
        $this->assertDatabaseCount('product_specs', 0);
    }

    public function test_invalid_specs_are_rejected(): void
    {
        $this->postJson('/api/admin/products', [
            ...$this->validInput(),
            'specs' => [
                ['label' => 'Ketebalan', 'value' => '0.75 mm'],
                ['label' => ' ketebalan ', 'value' => '1 mm'],
                ['label' => '', 'value' => ''],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'specs.2.label' => ['Label spesifikasi wajib diisi.'],
                'specs.2.value' => ['Nilai spesifikasi wajib diisi.'],
            ]);

        // Label kembar (tanpa membedakan huruf besar/kecil) dicek setelah aturan dasar lolos.
        $this->postJson('/api/admin/products', [
            ...$this->validInput(),
            'specs' => [
                ['label' => 'Ketebalan', 'value' => '0.75 mm'],
                ['label' => ' ketebalan ', 'value' => '1 mm'],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['specs.1.label' => 'Label spesifikasi tidak boleh sama.']);

        $tooManyKeys = array_map(
            fn (int $index) => ['label' => "Spek {$index}", 'value' => 'x', 'is_key' => true],
            range(1, ProductRequest::MAX_KEY_SPECS + 1),
        );
        $this->postJson('/api/admin/products', [...$this->validInput(), 'specs' => $tooManyKeys])
            ->assertUnprocessable()
            ->assertJsonPath('errors.specs.0', 'Maksimal '.ProductRequest::MAX_KEY_SPECS.' spesifikasi kunci.');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_catalog_shows_specs_of_published_products(): void
    {
        $product = Product::factory()->published()->create();
        ProductSpec::factory()->for($product)->key()->create(['label' => 'Ketebalan', 'value' => '0.75 mm']);

        $this->getJson("/api/catalog/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.specs.0', ['label' => 'Ketebalan', 'value' => '0.75 mm', 'is_key' => true]);

        $this->getJson('/api/catalog/products')
            ->assertOk()
            ->assertJsonPath('data.0.specs.0.label', 'Ketebalan');
    }

    /**
     * @return array<string, mixed>
     */
    private function validInput(?Product $product = null): array
    {
        return [
            'name' => $product->name ?? 'Kanal C 75',
            'category_id' => $product->category_id ?? Category::factory()->create()->id,
            'price' => 98000,
            ...($product ? [] : ['stock' => 10]),
            'status' => 'draft',
        ];
    }
}
