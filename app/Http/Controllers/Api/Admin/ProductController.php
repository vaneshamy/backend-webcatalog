<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkProductRequest;
use App\Http\Requests\BulkUpdateProductStatusRequest;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\UpdateProductStatusRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    private const IMAGE_DIRECTORY = 'products';

    /**
     * Kolom yang boleh dipakai untuk mengurutkan daftar admin (nilai `sort`).
     */
    private const SORTABLE_COLUMNS = ['created_at', 'name', 'price', 'stock'];

    /**
     * Daftar produk admin (semua status) dengan pencarian nama, filter kategori & status,
     * serta urutan `sort` (created_at|name|price|stock) + `direction` (asc|desc).
     * Nilai yang tidak dikenal diabaikan dan kembali ke urutan terbaru.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = ProductStatus::tryFrom($request->string('status')->toString());
        $perPage = min(max($request->integer('per_page', 10), 1), 100);
        $sort = in_array($request->query('sort'), self::SORTABLE_COLUMNS, true) ? $request->query('sort') : null;
        $direction = $request->query('direction') === 'asc' ? 'asc' : 'desc';

        $products = Product::query()
            ->with('category')
            ->search($request->string('search')->toString())
            ->when($request->integer('category_id'), fn (Builder $query, int $id) => $query->where('category_id', $id))
            ->when($status, fn (Builder $query, ProductStatus $status) => $query->where('status', $status))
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
        $product = new Product($request->safe()->except(['image', 'remove_image']));

        if ($request->hasFile('image')) {
            $product->image_path = $request->file('image')->store(self::IMAGE_DIRECTORY, 'public');
        }

        $product->save();

        return new ProductResource($product->load('category'));
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load('category'));
    }

    /**
     * Gambar baru menggantikan yang lama; remove_image=1 menghapus gambar tanpa pengganti.
     * File lama baru dihapus setelah data tersimpan.
     */
    public function update(ProductRequest $request, Product $product): ProductResource
    {
        $product->fill($request->safe()->except(['image', 'remove_image']));
        $oldImage = $product->image_path;

        if ($request->hasFile('image')) {
            $product->image_path = $request->file('image')->store(self::IMAGE_DIRECTORY, 'public');
        } elseif ($request->boolean('remove_image')) {
            $product->image_path = null;
        }

        $product->save();

        if ($oldImage && $oldImage !== $product->image_path) {
            Storage::disk('public')->delete($oldImage);
        }

        return new ProductResource($product->load('category'));
    }

    /**
     * Ubah status publikasi saja (mis. langsung dari tabel produk).
     */
    public function updateStatus(UpdateProductStatusRequest $request, Product $product): ProductResource
    {
        $product->update(['status' => $request->enum('status', ProductStatus::class)]);

        return new ProductResource($product->load('category'));
    }

    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }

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
        $products = Product::query()->whereKey($request->productIds())->get(['id', 'image_path']);

        DB::transaction(fn () => Product::query()->whereKey($products->modelKeys())->delete());

        $images = $products->pluck('image_path')->filter()->all();
        if ($images !== []) {
            Storage::disk('public')->delete($images);
        }

        return response()->json([
            'message' => "{$products->count()} produk dihapus.",
            'deleted' => $products->count(),
        ]);
    }
}
