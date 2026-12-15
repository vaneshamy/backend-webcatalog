<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class StockAlertController extends Controller
{
    private const LIMIT = 20;

    /**
     * Notifikasi admin: produk Published yang stoknya habis atau menipis,
     * stok paling sedikit lebih dulu. Produk draft/archived tidak dihitung karena tidak tampil di katalog.
     */
    public function __invoke(): JsonResponse
    {
        $alerts = Product::query()->published()->needsRestock();

        $products = (clone $alerts)
            ->orderBy('stock')
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get(['id', 'name', 'stock']);

        return response()->json([
            'data' => $products->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'stock' => $product->stock,
            ]),
            'meta' => [
                'total' => (clone $alerts)->count(),
                'out_of_stock' => (clone $alerts)->outOfStock()->count(),
                'threshold' => Product::LOW_STOCK_THRESHOLD,
            ],
        ]);
    }
}
