<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Relasi `items.product` dan `user` wajib sudah di-eager load oleh controller.
 * `items[].product` berisi data produk terkini (null bila produknya sudah dihapus).
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'note' => $this->note,
            'status' => $this->status,
            'status_label' => $this->status->label(),
            'next_statuses' => array_map(fn (OrderStatus $status) => $status->value, $this->status->nextStatuses()),
            'fulfillment' => $this->fulfillment,
            'fulfillment_label' => $this->fulfillment->label(),
            'shipping_cost' => (float) $this->shipping_cost,
            'shipping_address' => $this->shipping_address,
            'items_total' => $this->itemsTotal(),
            'total' => $this->total(),
            'items' => $this->items->map(fn (OrderItem $item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'unit_price' => (float) $item->unit_price,
                'unit' => $item->unit,
                'quantity' => $item->quantity,
                'subtotal' => $item->subtotal(),
                'product' => $item->product ? [
                    'id' => $item->product->id,
                    'slug' => $item->product->slug,
                    'stock' => $item->product->stock,
                ] : null,
            ])->values(),
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
