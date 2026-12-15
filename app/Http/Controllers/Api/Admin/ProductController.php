<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\UpdateProductStatusRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    private const IMAGE_DIRECTORY = 'products';

    /**
     * Daftar produk admin (semua status) dengan pencarian nama, filter kategori & status.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = ProductStatus::tryFrom($request->string('status')->toString());
        $perPage = min(max($request->integer('per_page', 10), 1), 100);

        $products = Product::query()
            ->with('category')
            ->search($request->string('search')->toString())
            ->when($request->integer('category_id'), fn (Builder $query, int $id) => $query->where('category_id', $id))
            ->when($status, fn (Builder $query, ProductStatus $status) => $query->where('status', $status))
            ->newestFirst()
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
}
