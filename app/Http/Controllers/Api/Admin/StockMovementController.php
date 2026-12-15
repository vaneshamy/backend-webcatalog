<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStockMovementRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\StockMovementResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockMovementController extends Controller
{
    private const PER_PAGE = 10;

    private const MAX_STOCK = 4_294_967_295;

    /**
     * Riwayat stok satu produk, terbaru lebih dulu.
     */
    public function index(Product $product): AnonymousResourceCollection
    {
        return StockMovementResource::collection(
            $product->stockMovements()->with('user:id,name')->paginate(self::PER_PAGE),
        );
    }

    /**
     * Catat barang masuk/keluar. Baris produk dikunci selama transaksi sehingga perubahan
     * bersamaan dijalankan bergantian dan tidak saling menimpa; stok tidak boleh minus.
     * Saldo produk dan baris mutasi tersimpan bersamaan atau tidak sama sekali.
     */
    public function store(StoreStockMovementRequest $request, Product $product): JsonResponse
    {
        $movement = DB::transaction(function () use ($request, $product) {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $stockAfter = $locked->stock + $request->signedQuantity();

            if ($stockAfter < 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Stok tidak cukup. Stok saat ini {$locked->stock}.",
                ]);
            }
            if ($stockAfter > self::MAX_STOCK) {
                throw ValidationException::withMessages(['quantity' => 'Stok hasil perubahan terlalu besar.']);
            }

            $locked->update(['stock' => $stockAfter]);

            return $locked->stockMovements()->create([
                'user_id' => $request->user()->id,
                'quantity' => $request->signedQuantity(),
                'stock_after' => $stockAfter,
                'reason' => $request->reason(),
                'note' => $request->validated('note'),
            ]);
        });

        return (new StockMovementResource($movement->load('user:id,name')))
            ->additional(['product' => new ProductResource($product->fresh(['category', 'images']))])
            ->response()
            ->setStatusCode(201);
    }
}
