<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\InsufficientStockException;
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
     * Catat barang masuk/keluar; stok tidak boleh minus (lihat Product::adjustStock).
     */
    public function store(StoreStockMovementRequest $request, Product $product): JsonResponse
    {
        try {
            $movement = DB::transaction(fn () => $product->adjustStock($request->signedQuantity(), $request->reason(), [
                'user_id' => $request->user()->id,
                'note' => $request->validated('note'),
            ]));
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages([
                'quantity' => "Stok tidak cukup. Stok saat ini {$exception->product->stock}.",
            ]);
        }

        return (new StockMovementResource($movement->load('user:id,name')))
            ->additional(['product' => new ProductResource($product->fresh(['category', 'images', 'specs', 'variants']))])
            ->response()
            ->setStatusCode(201);
    }
}
