<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Enums\StockMovementReason;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['category_id', 'name', 'price', 'stock', 'description', 'status'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasUniqueSlug;

    /**
     * Stok di atas 0 sampai batas ini dianggap menipis (sama dengan LOW_STOCK_THRESHOLD di frontend).
     */
    public const LOW_STOCK_THRESHOLD = 10;

    /**
     * Stok awal produk baru langsung tercatat sebagai mutasi pertama, sehingga setiap angka
     * stok punya asal-usul. Dijalankan di dalam transaksi penyimpanan produk (bila ada).
     */
    protected static function booted(): void
    {
        static::created(function (Product $product): void {
            $product->stockMovements()->create([
                'user_id' => auth()->id(),
                'quantity' => $product->stock,
                'stock_after' => $product->stock,
                'reason' => StockMovementReason::InitialStock,
            ]);
        });
    }

    /**
     * Produk hanya boleh tampil di katalog (Published) bila punya minimal satu foto.
     */
    public const PUBLISH_REQUIRES_IMAGE_MESSAGE = 'Produk wajib punya minimal 1 foto sebelum dipublikasikan ke katalog.';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock' => 'integer',
            'status' => ProductStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Riwayat stok, terbaru lebih dulu.
     *
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    /**
     * Gambar produk berurutan; elemen pertama adalah cover.
     *
     * @return HasMany<ProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Hanya produk yang boleh tampil di katalog publik.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', ProductStatus::Published);
    }

    /**
     * Cari berdasarkan nama produk; kata kunci kosong diabaikan.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term !== '') {
            $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%');
        }
    }

    /**
     * Stok habis (0).
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function outOfStock(Builder $query): void
    {
        $query->where('stock', 0);
    }

    /**
     * Stok menipis: masih ada, tapi tidak lebih dari LOW_STOCK_THRESHOLD.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function lowStock(Builder $query): void
    {
        $query->whereBetween('stock', [1, self::LOW_STOCK_THRESHOLD]);
    }

    /**
     * Stok habis atau menipis (perlu diisi ulang).
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function needsRestock(Builder $query): void
    {
        $query->where('stock', '<=', self::LOW_STOCK_THRESHOLD);
    }

    /**
     * Produk tanpa satu pun gambar.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function withoutImages(Builder $query): void
    {
        $query->doesntHave('images');
    }

    /**
     * Urutan terbaru lebih dulu (id sebagai penentu bila waktu sama).
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->latest()->orderByDesc('id');
    }
}
