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
     * Draft yang dibuat lebih lama dari ini dianggap terlupakan.
     */
    private const STALE_DRAFT_DAYS = 7;

    /**
     * Rentang hari penjualan yang dihitung untuk produk terlaris.
     */
    private const TOP_SELLING_DAYS = 30;

    /**
     * Ringkasan: total produk, jumlah per status, total kategori, 5 produk terbaru,
     * hal yang perlu ditindaklanjuti admin, dan 5 produk terlaris.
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

        $latestProducts = Product::query()->with(['category', 'images'])->newestFirst()->limit(5)->get();

        $attention = [
            'out_of_stock' => Product::query()->published()->outOfStock()->count(),
            'low_stock' => Product::query()->published()->lowStock()->count(),
            'stale_drafts' => Product::query()
                ->where('status', ProductStatus::Draft)
                ->where('created_at', '<', now()->subDays(self::STALE_DRAFT_DAYS))
                ->count(),
        ];

        return response()->json([
            'data' => [
                'total_products' => $statusCounts->sum(),
                'total_categories' => Category::query()->count(),
                'status_counts' => $statusCounts,
                'latest_products' => ProductResource::collection($latestProducts),
                'attention' => $attention,
                'low_stock_threshold' => Product::LOW_STOCK_THRESHOLD,
                'stale_draft_days' => self::STALE_DRAFT_DAYS,
                'top_selling' => $this->topSelling(),
                'top_selling_days' => self::TOP_SELLING_DAYS,
            ],
        ]);
    }

    /**
     * Lima produk dengan penjualan terbanyak (semua status) selama TOP_SELLING_DAYS hari terakhir;
     * lihat Product::withUnitsSold.
     *
     * @return list<array{product: ProductResource, sold: int}>
     */
    private function topSelling(): array
    {
        $since = now()->subDays(self::TOP_SELLING_DAYS);

        return Product::query()
            ->with(['category', 'images'])
            ->withUnitsSold($since)
            ->sold($since)
            ->orderByDesc('units_sold')
            ->orderBy('id')
            ->limit(5)
            ->get()
            ->map(fn (Product $product) => [
                'product' => ProductResource::make($product),
                'sold' => (int) $product->units_sold,
            ])
            ->all();
    }
}
