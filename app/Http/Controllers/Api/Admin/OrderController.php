<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderRequest;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    private const PER_PAGE = 10;

    private const RELATIONS = ['items.product:id,slug,stock', 'user:id,name'];

    /**
     * Daftar pesanan terbaru lebih dulu, dengan filter `status` dan pencarian
     * kode pesanan / nama / nomor pembeli (`search`).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = OrderStatus::tryFrom($request->string('status')->toString());

        $orders = Order::query()
            ->with(self::RELATIONS)
            ->search($request->string('search')->toString())
            ->when($status, fn (Builder $query, OrderStatus $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    /**
     * Pesanan baru selalu berstatus Baru; stok belum dipotong sampai dikonfirmasi.
     */
    public function store(OrderRequest $request): JsonResponse
    {
        $order = DB::transaction(function () use ($request) {
            $order = Order::create([
                ...$request->orderAttributes(),
                'user_id' => $request->user()->id,
                'status' => OrderStatus::Pending,
            ]);
            $order->items()->createMany($request->orderItems());

            return $order;
        });

        return (new OrderResource($order->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load(self::RELATIONS));
    }

    /**
     * Hanya pesanan berstatus Baru yang bisa diubah: setelah dikonfirmasi, stok sudah dipotong
     * sesuai barisnya. Baris lama diganti seluruhnya dan harga disalin ulang dari produk.
     */
    public function update(OrderRequest $request, Order $order): OrderResource|JsonResponse
    {
        if ($order->status !== OrderStatus::Pending) {
            return response()->json([
                'message' => "Pesanan {$order->code} sudah {$order->status->label()} dan tidak bisa diubah.",
            ], 409);
        }

        DB::transaction(function () use ($request, $order): void {
            $order->update($request->orderAttributes());
            $order->items()->delete();
            $order->items()->createMany($request->orderItems());
        });

        return new OrderResource($order->load(self::RELATIONS));
    }

    /**
     * Konfirmasi memotong stok, batal setelah konfirmasi mengembalikannya (lihat Order::changeStatus).
     */
    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): OrderResource
    {
        $order->changeStatus($request->status(), $request->user());

        return new OrderResource($order->load(self::RELATIONS));
    }
}
