<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Katalog produk berbentuk buku A4 (PDF) berisi semua produk Published.
 *
 * Mencetak lewat Chromium butuh beberapa detik, jadi PDF disimpan di disk `local` dan
 * dipakai ulang sampai data katalog (produk, gambar, kategori) atau desainnya berubah.
 */
class KatalogPdf
{
    private const DIRECTORY = 'katalog';

    /** Sampul, tentang, daftar isi. */
    public const FRONT_PAGES = 3;

    public function __construct(private Chromium $chromium) {}

    /**
     * Path absolut PDF terbaru; dicetak ulang bila sudah tidak sesuai data.
     *
     * @throws RuntimeException|LockTimeoutException
     */
    public function path(): string
    {
        $disk = Storage::disk('local');
        $file = self::DIRECTORY.'/katalog-'.$this->fingerprint().'.pdf';

        if ($disk->exists($file)) {
            return $disk->path($file);
        }

        // Satu pencetakan dalam satu waktu; request lain menunggu lalu memakai hasilnya.
        return Cache::lock('katalog-pdf', (int) config('katalog.timeout', 90) + 30)
            ->block((int) config('katalog.timeout', 90), function () use ($disk, $file): string {
                if (! $disk->exists($file)) {
                    $pdf = $this->chromium->pdfFromHtml($this->html());
                    $disk->delete($disk->files(self::DIRECTORY));
                    $disk->put($file, $pdf);
                }

                return $disk->path($file);
            });
    }

    /**
     * Dokumen HTML katalog yang dicetak Chromium.
     */
    public function html(): string
    {
        return view('katalog.book', $this->viewData())->render();
    }

    /**
     * Berubah setiap kali isi katalog berubah: produk Published, gambar, kategori, atau desain.
     */
    public function fingerprint(): string
    {
        $summary = fn (Builder $query): array => (array) $query->toBase()
            ->selectRaw('count(*) as total, max(updated_at) as updated, max(id) as last_id')
            ->first();

        return substr(md5((string) json_encode([
            $summary(Product::query()->published()),
            $summary(ProductImage::query()),
            $summary(Category::query()),
            config('katalog.company'),
            config('katalog.per_page'),
            @filemtime(resource_path('views/katalog/book.blade.php')),
        ])), 0, 16);
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(): array
    {
        /** @var Collection<int, Category> $categories */
        $categories = Category::query()
            ->whereHas('products', fn (Builder $query) => $query->published())
            ->with(['products' => fn ($query) => $query->published()->with('images')->orderBy('name')])
            ->orderBy('name')
            ->get();

        $perPage = max(1, (int) config('katalog.per_page', 6));
        $nextPage = self::FRONT_PAGES + 1;
        $sections = [];

        foreach ($categories->values() as $index => $category) {
            $chunks = $category->products->chunk($perPage)->values();
            $sections[] = [
                'number' => $index + 1,
                'category' => $category,
                'startPage' => $nextPage,
                'pages' => $chunks,
            ];
            $nextPage += $chunks->count();
        }

        return [
            'company' => config('katalog.company'),
            'sections' => $sections,
            'totalProducts' => $categories->sum(fn (Category $category) => $category->products->count()),
            'totalCategories' => $categories->count(),
            'backPage' => $nextPage,
            'year' => now()->year,
            'printedAt' => now()->locale('id')->translatedFormat('j F Y'),
            'imageSrc' => $this->imageSrc(...),
            'rupiah' => fn (float|string $price): string => 'Rp '.number_format((float) $price, 0, ',', '.'),
        ];
    }

    /**
     * Cover produk sebagai URL file:// (Chromium membaca langsung dari disk), atau null.
     */
    private function imageSrc(Product $product): ?string
    {
        $cover = $product->images->first();

        if ($cover === null || ! Storage::disk('public')->exists($cover->path)) {
            return null;
        }

        return Chromium::fileUrl(Storage::disk('public')->path($cover->path));
    }
}
