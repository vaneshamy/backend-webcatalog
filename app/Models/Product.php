<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Enums\StockMovementReason;
use App\Exceptions\InsufficientStockException;
use Carbon\CarbonInterface;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

#[Fillable(['category_id', 'name', 'price', 'unit', 'stock', 'description', 'status'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasUniqueSlug;

    /**
     * Stok di atas 0 sampai batas ini dianggap menipis (sama dengan LOW_STOCK_THRESHOLD di frontend).
     */
    public const LOW_STOCK_THRESHOLD = 10;

    /**
     * Batas kolom stok (unsigned int).
     */
    public const MAX_STOCK = 4_294_967_295;

    /** Satuan bawaan bila admin tidak mengisinya (sama dengan default kolom). */
    public const DEFAULT_UNIT = 'pcs';

    /**
     * Satuan jual yang boleh dipilih admin (sama dengan UNITS di frontend).
     *
     * @var list<string>
     */
    public const UNITS = ['batang', 'lembar', 'pcs', 'm', 'm²', 'roll', 'dus', 'pak', 'set'];

    /**
     * Relasi yang dimuat untuk detail produk di admin (form, detail, hasil ubah stok).
     *
     * @var list<string>
     */
    public const DETAIL_RELATIONS = ['category', 'images', 'specs', 'variants'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'unit' => self::DEFAULT_UNIT,
    ];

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
     * Ubah stok dan catat mutasinya. Wajib dipanggil di dalam DB::transaction: baris produk
     * dikunci sehingga perubahan bersamaan dijalankan bergantian dan tidak saling menimpa.
     * Saldo produk dan baris mutasi tersimpan bersamaan atau tidak sama sekali.
     *
     * @param  int  $quantity  Bertanda: positif = masuk, negatif = keluar.
     * @param  array{user_id?: int|null, order_id?: int|null, note?: string|null}  $attributes
     *
     * @throws InsufficientStockException bila stok akan menjadi minus.
     */
    public function adjustStock(int $quantity, StockMovementReason $reason, array $attributes = []): StockMovement
    {
        $locked = static::query()->lockForUpdate()->findOrFail($this->id);
        $stockAfter = $locked->stock + $quantity;

        if ($stockAfter < 0) {
            throw new InsufficientStockException($locked, -$quantity);
        }
        if ($stockAfter > self::MAX_STOCK) {
            throw ValidationException::withMessages(['quantity' => 'Stok hasil perubahan terlalu besar.']);
        }

        $locked->update(['stock' => $stockAfter]);
        $this->stock = $stockAfter;
        $this->syncOriginalAttribute('stock');

        return $locked->stockMovements()->create([
            ...$attributes,
            'quantity' => $quantity,
            'stock_after' => $stockAfter,
            'reason' => $reason,
        ]);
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
     * Spesifikasi terurut sesuai susunan di form admin.
     *
     * @return HasMany<ProductSpec, $this>
     */
    public function specs(): HasMany
    {
        return $this->hasMany(ProductSpec::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Varian model & warna, terurut per jenis sesuai susunan di form admin.
     *
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('type', 'desc')->orderBy('position')->orderBy('id');
    }

    /**
     * Jumlah produk per status dari query yang diberikan; status tanpa produk tetap bernilai 0.
     *
     * @param  Builder<Product>  $query
     * @return Collection<string, int>
     */
    public static function countByStatus(Builder $query): Collection
    {
        $countsByStatus = $query->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return collect(ProductStatus::values())
            ->mapWithKeys(fn (string $status) => [$status => (int) ($countsByStatus[$status] ?? 0)]);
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
     * Tambah kolom `units_sold`: jumlah terjual bersih (terjual dikurangi pesanan yang dibatalkan),
     * sejak `$since` atau sepanjang waktu.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function withUnitsSold(Builder $query, ?CarbonInterface $since = null): void
    {
        $query->addSelect(['units_sold' => self::unitsSoldQuery($since)]);
    }

    /**
     * Hanya produk yang pernah terjual (bersih) sejak `$since`.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function sold(Builder $query, ?CarbonInterface $since = null): void
    {
        $query->where(self::unitsSoldQuery($since), '>', 0);
    }

    private static function unitsSoldQuery(?CarbonInterface $since): QueryBuilder
    {
        return DB::table('stock_movements')
            ->selectRaw('coalesce(sum(-stock_movements.quantity), 0)')
            ->whereColumn('stock_movements.product_id', 'products.id')
            ->whereIn('stock_movements.reason', StockMovementReason::salesValues())
            ->when($since, fn (QueryBuilder $query, CarbonInterface $since) => $query->where('stock_movements.created_at', '>=', $since));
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
