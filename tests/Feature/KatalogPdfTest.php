<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Support\Chromium;
use App\Support\KatalogPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class KatalogPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_catalog_book_lists_only_published_products_by_category(): void
    {
        $roof = Category::factory()->create(['name' => 'Rangka Atap']);
        $ceiling = Category::factory()->create(['name' => 'Plafon']);
        Product::factory()->published()->for($roof)->create(['name' => 'Kanal C 75', 'price' => 98000]);
        Product::factory()->for($roof)->create(['name' => 'Kanal Draft']);
        Product::factory()->archived()->for($ceiling)->create(['name' => 'Plafon Lama']);

        $html = app(KatalogPdf::class)->html();

        $this->assertStringContainsString('Kanal C 75', $html);
        $this->assertStringContainsString('Rp 98.000', $html);
        $this->assertStringNotContainsString('Kanal Draft', $html);
        $this->assertStringNotContainsString('Plafon Lama', $html);
        // Kategori tanpa produk Published tidak mendapat halaman.
        $this->assertStringNotContainsString('>Plafon<', $html);
    }

    public function test_pdf_is_reused_until_the_catalog_changes(): void
    {
        $product = Product::factory()->published()->create();

        $this->mock(Chromium::class, function (MockInterface $mock): void {
            $mock->shouldReceive('pdfFromHtml')->twice()->andReturn('%PDF-1 first', '%PDF-1 second');
        });

        $this->get('/api/catalog/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('katalog-kencana-'.now()->format('Y-m-d').'.pdf');
        $this->get('/api/catalog/pdf')->assertOk();

        $this->travel(1)->minutes();
        $product->update(['price' => 12345]);

        $response = $this->get('/api/catalog/pdf')->assertOk();

        $this->assertSame('%PDF-1 second', file_get_contents($response->baseResponse->getFile()->getPathname()));
        $this->assertCount(1, Storage::disk('local')->files('katalog'));
    }

    public function test_unavailable_browser_returns_service_unavailable(): void
    {
        $this->mock(Chromium::class, function (MockInterface $mock): void {
            $mock->shouldReceive('pdfFromHtml')->andThrow(new RuntimeException('Chrome/Chromium tidak ditemukan di server.'));
        });

        $this->getJson('/api/catalog/pdf')
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Katalog PDF belum bisa dibuat. Silakan coba lagi nanti.');
    }

    public function test_file_url_keeps_the_windows_drive_letter(): void
    {
        $this->assertSame('file:///C:/data/foto%20baru.jpg', Chromium::fileUrl('C:\\data\\foto baru.jpg'));
        $this->assertSame('file:///var/www/foto.jpg', Chromium::fileUrl('/var/www/foto.jpg'));
    }
}
