<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ProductStatus;
use App\Enums\ProductVariantType;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkProductRequest;
use App\Http\Requests\BulkUpdateProductStatusRequest;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\UpdateProductStatusRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProductController extends Controller
{
    private const IMAGE_DIRECTORY = 'products';

    private const RELATIONS = ['category', 'images', 'specs', 'variants'];

    /**
     * Kolom yang boleh dipakai untuk mengurutkan daftar admin (nilai `sort`).
     */
    private const SORTABLE_COLUMNS = ['created_at', 'name', 'price', 'stock'];

    /**
     * Daftar produk admin (semua status) dengan pencarian nama, filter kategori & status,
     * serta urutan `sort` (created_at|name|price|stock) + `direction` (asc|desc).
     * Nilai yang tidak dikenal diabaikan dan kembali ke urutan terbaru.
     * Filter tambahan dari dashboard: `stock` (out = habis, low = menipis) dan `image=none`.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = ProductStatus::tryFrom($request->string('status')->toString());
        $perPage = min(max($request->integer('per_page', 10), 1), 100);
        $sort = in_array($request->query('sort'), self::SORTABLE_COLUMNS, true) ? $request->query('sort') : null;
        $direction = $request->query('direction') === 'asc' ? 'asc' : 'desc';

        $products = Product::query()
            ->with(self::RELATIONS)
            ->search($request->string('search')->toString())
            ->when($request->integer('category_id'), fn (Builder $query, int $id) => $query->where('category_id', $id))
            ->when($status, fn (Builder $query, ProductStatus $status) => $query->where('status', $status))
            ->when($request->query('stock') === 'out', fn (Builder $query) => $query->outOfStock())
            ->when($request->query('stock') === 'low', fn (Builder $query) => $query->lowStock())
            ->when($request->query('image') === 'none', fn (Builder $query) => $query->withoutImages())
            ->when(
                $sort,
                fn (Builder $query, string $column) => $query->orderBy($column, $direction)->orderBy('id', $direction),
                fn (Builder $query) => $query->newestFirst(),
            )
            ->paginate($perPage)
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function store(ProductRequest $request): ProductResource
    {
        $product = new Product($request->productAttributes());
        $this->saveProduct($request, $product);

        return new ProductResource($product->load(self::RELATIONS));
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load(self::RELATIONS));
    }

    public function update(ProductRequest $request, Product $product): ProductResource
    {
        $product->fill($request->productAttributes());
        $this->saveProduct($request, $product);

        return new ProductResource($product->load(self::RELATIONS));
    }

    /**
     * Ubah status publikasi saja (mis. langsung dari tabel produk).
     */
    public function updateStatus(UpdateProductStatusRequest $request, Product $product): ProductResource
    {
        $product->update(['status' => $request->enum('status', ProductStatus::class)]);

        return new ProductResource($product->load(self::RELATIONS));
    }

    public function destroy(Product $product): JsonResponse
    {
        $paths = $product->images()->pluck('path')->all();

        // Baris gambar ikut terhapus lewat cascade foreign key.
        $product->delete();
        Storage::disk('public')->delete($paths);

        return response()->json(['message' => 'Produk dihapus.']);
    }

    /**
     * Ubah status beberapa produk sekaligus.
     */
    public function bulkUpdateStatus(BulkUpdateProductStatusRequest $request): JsonResponse
    {
        $status = $request->enum('status', ProductStatus::class);
        $updated = Product::query()->whereKey($request->productIds())->update(['status' => $status]);

        return response()->json([
            'message' => "{$updated} produk diubah menjadi {$status->name}.",
            'updated' => $updated,
        ]);
    }

    /**
     * Hapus beberapa produk sekaligus. Data dihapus dalam satu transaksi,
     * file gambarnya baru dihapus setelah transaksi berhasil.
     */
    public function bulkDestroy(BulkProductRequest $request): JsonResponse
    {
        $products = Product::query()->whereKey($request->productIds())->with('images:id,product_id,path')->get(['id']);

        DB::transaction(fn () => Product::query()->whereKey($products->modelKeys())->delete());

        Storage::disk('public')->delete($products->pluck('images')->flatten()->pluck('path')->all());

        return response()->json([
            'message' => "{$products->count()} produk dihapus.",
            'deleted' => $products->count(),
        ]);
    }

    /**
     * Simpan produk beserta galeri, spesifikasi & variannya dalam satu transaksi. File baru diunggah lebih
     * dulu dan dihapus lagi bila penyimpanan gagal; file gambar yang dibuang baru dihapus setelah berhasil.
     */
    private function saveProduct(ProductRequest $request, Product $product): void
    {
        $uploadedPaths = array_map(
            fn (UploadedFile $file) => $file->store(self::IMAGE_DIRECTORY, 'public'),
            $request->uploadedImages(),
        );

        try {
            $removedPaths = DB::transaction(function () use ($request, $product, $uploadedPaths): array {
                $product->save();
                $this->syncSpecs($product, $request->specs());

                $removedPaths = $this->syncImages($product, $request->finalImageOrder($product->images()->pluck('id')->all()), $uploadedPaths);
                // Setelah galeri tersusun, posisi foto = indeks yang dipilih untuk varian model.
                $this->syncVariants($product, $request->variants());

                return $removedPaths;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($uploadedPaths);

            throw $exception;
        }

        Storage::disk('public')->delete($removedPaths);
    }

    /**
     * Ganti seluruh spesifikasi dengan daftar baru (urutan = posisi). Null = tidak diubah.
     *
     * @param  list<array{label: string, value: string, is_key: bool}>|null  $specs
     */
    private function syncSpecs(Product $product, ?array $specs): void
    {
        if ($specs === null) {
            return;
        }

        $product->specs()->delete();
        $product->specs()->createMany(array_map(
            fn (array $spec, int $position) => [...$spec, 'position' => $position],
            $specs,
            array_keys($specs),
        ));
    }

    /**
     * Ganti seluruh varian dengan daftar baru (urutan per jenis = posisi). Null = tidak diubah.
     *
     * @param  list<array{type: ProductVariantType, name: string, color_hex: string|null, image_index: int|null}>|null  $variants
     */
    private function syncVariants(Product $product, ?array $variants): void
    {
        if ($variants === null) {
            return;
        }

        $imageIds = $product->images()->pluck('id')->all();
        $positions = [];

        $product->variants()->delete();
        foreach ($variants as $variant) {
            $type = $variant['type']->value;
            $product->variants()->create([
                'type' => $variant['type'],
                'name' => $variant['name'],
                'color_hex' => $variant['color_hex'],
                'product_image_id' => $variant['image_index'] !== null ? ($imageIds[$variant['image_index']] ?? null) : null,
                'position' => $positions[$type] = ($positions[$type] ?? -1) + 1,
            ]);
        }
    }

    /**
     * Terapkan susunan akhir galeri: posisi 0 adalah cover.
     *
     * @param  list<array{0: 'id'|'new', 1: int}>  $order
     * @param  list<string>  $uploadedPaths
     * @return list<string> path file gambar lama yang dibuang
     */
    private function syncImages(Product $product, array $order, array $uploadedPaths): array
    {
        $existing = $product->images()->get()->keyBy('id');
        $keptIds = [];

        foreach ($order as $position => [$kind, $reference]) {
            if ($kind === 'id') {
                $existing[$reference]->update(['position' => $position]);
                $keptIds[] = $reference;
            } else {
                $product->images()->create(['path' => $uploadedPaths[$reference], 'position' => $position]);
            }
        }

        $removed = $existing->except($keptIds);
        ProductImage::query()->whereKey($removed->modelKeys())->delete();

        return $removed->pluck('path')->values()->all();
    }
}
