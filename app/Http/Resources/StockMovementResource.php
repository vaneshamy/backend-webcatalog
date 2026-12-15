<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Relasi `user` wajib sudah di-eager load oleh controller. `user` null berarti dicatat sistem
 * (mis. stok awal dari seeder/migrasi) atau admin pencatatnya sudah dihapus.
 *
 * @mixin StockMovement
 */
class StockMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quantity' => $this->quantity,
            'stock_after' => $this->stock_after,
            'reason' => $this->reason,
            'reason_label' => $this->reason->label(),
            'note' => $this->note,
            'order' => $this->order_id ? ['id' => $this->order_id, 'code' => Order::codeFor($this->order_id)] : null,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'created_at' => $this->created_at,
        ];
    }
}
