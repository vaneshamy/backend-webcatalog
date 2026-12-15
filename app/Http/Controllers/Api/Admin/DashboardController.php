<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Draft yang dibuat lebih lama dari ini dianggap terlupakan.
     */
    private const STALE_DRAFT_DAYS = 7;

    /**
     * Ringkasan: total produk, jumlah per status, total kategori, 5 produk terbaru,
     * hal yang perlu ditindaklanjuti admin, nilai stok, dan kategori tanpa produk Published.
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
            'without_image' => Product::query()->published()->withoutImages()->count(),
            'stale_drafts' => Product::query()
                ->where('status', ProductStatus::Draft)
                ->where('created_at', '<', now()->subDays(self::STALE_DRAFT_DAYS))
                ->count(),
        ];

        $emptyCategories = Category::query()
            ->whereDoesntHave('products', fn (Builder $query) => $query->published())
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return response()->json([
            'data' => [
                'total_products' => $statusCounts->sum(),
                'total_categories' => Category::query()->count(),
                'status_counts' => $statusCounts,
                'latest_products' => ProductResource::collection($latestProducts),
                'attention' => $attention,
                'low_stock_threshold' => Product::LOW_STOCK_THRESHOLD,
                'stale_draft_days' => self::STALE_DRAFT_DAYS,
                // Nilai stok yang tampil di katalog: jumlah harga × stok produk Published.
                'inventory_value' => (float) Product::query()->published()->sum(DB::raw('price * stock')),
                'empty_categories' => $emptyCategories,
            ],
        ]);
    }
}
