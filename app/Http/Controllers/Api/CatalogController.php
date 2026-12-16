<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Katalog publik (tanpa login): hanya produk berstatus published.
 */
class CatalogController extends Controller
{
    private const PER_PAGE = 12;

    private const BEST_SELLER_COUNT = 4;

    /**
     * Relasi untuk kartu produk (cover, kategori, chip spesifikasi kunci).
     */
    private const CARD_RELATIONS = ['category', 'images', 'specs'];

    public function products(Request $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->published()
            ->with(self::CARD_RELATIONS)
            ->search($request->string('search')->toString())
            ->when(
                $request->filled('category'),
                fn (Builder $query) => $query->whereRelation('category', 'slug', $request->string('category')->toString()),
            )
            ->newestFirst()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return ProductResource::collection($products);
    }

    /**
     * Produk terlaris untuk beranda (`limit` 1–12, bawaan 4): urut jumlah terjual sepanjang waktu.
     * Bila penjualan belum cukup, sisanya diisi produk terbaru. Angka penjualan tidak ditampilkan.
     */
    public function bestSellers(Request $request): AnonymousResourceCollection
    {
        $limit = min(max($request->integer('limit', self::BEST_SELLER_COUNT), 1), self::PER_PAGE);

        $products = Product::query()
            ->published()
            ->with(self::CARD_RELATIONS)
            ->withUnitsSold()
            ->orderByDesc('units_sold')
            ->newestFirst()
            ->limit($limit)
            ->get();

        return ProductResource::collection($products);
    }

    /**
     * Produk draft/archived dianggap tidak ada (404), meskipun slug-nya benar.
     */
    public function product(string $slug): ProductResource
    {
        $product = Product::query()
            ->published()
            ->with(['category.highlights', 'images', 'specs', 'variants'])
            ->where('slug', $slug)
            ->firstOrFail();

        return new ProductResource($product);
    }

    /**
     * Kategori untuk filter katalog; products_count hanya menghitung produk published.
     */
    public function categories(): AnonymousResourceCollection
    {
        $categories = Category::query()
            ->with('highlights')
            ->withCount(['products' => fn (Builder $query) => $query->published()])
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }
}
