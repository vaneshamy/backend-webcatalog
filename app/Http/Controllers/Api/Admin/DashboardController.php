<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /**
     * Ringkasan: total produk, jumlah per status, total kategori, 5 produk terbaru.
     */
    public function __invoke(): JsonResponse
    {
        $countsByStatus = Product::query()
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Status tanpa produk tetap tampil dengan nilai 0.
        $statusCounts = collect(ProductStatus::values())
            ->mapWithKeys(fn (string $status) => [$status => (int) ($countsByStatus[$status] ?? 0)]);

        $latestProducts = Product::query()->with('category')->newestFirst()->limit(5)->get();

        return response()->json([
            'data' => [
                'total_products' => $statusCounts->sum(),
                'total_categories' => Category::query()->count(),
                'status_counts' => $statusCounts,
                'latest_products' => ProductResource::collection($latestProducts),
            ],
        ]);
    }
}
