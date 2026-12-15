<?php

namespace App\Models;

use App\Enums\OrderFulfillment;
use App\Enums\OrderStatus;
use App\Enums\StockMovementReason;
use App\Exceptions\InsufficientStockException;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pesanan WhatsApp yang dicatat admin. Stok dipotong saat dikonfirmasi dan dikembalikan
 * bila pesanan terkonfirmasi dibatalkan; setiap perubahan tercatat sebagai mutasi stok.
 */
#[Fillable(['user_id', 'customer_name', 'customer_phone', 'note', 'fulfillment', 'shipping_cost', 'shipping_address', 'status'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    public const CODE_PREFIX = 'ORD-';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'fulfillment' => OrderFulfillment::class,
            'shipping_cost' => 'decimal:2',
        ];
    }

    /**
     * Kode pesanan untuk admin & pembeli, mis. ORD-00012.
     */
    public static function codeFor(int $id): string
    {
        return self::CODE_PREFIX.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function code(): Attribute
    {
        return Attribute::get(fn (): string => self::codeFor($this->id));
    }

    /**
     * Jumlah harga barang (relasi `items` harus sudah dimuat).
     */
    public function itemsTotal(): float
    {
        return (float) $this->items->sum(fn (OrderItem $item) => $item->subtotal());
    }

    /**
     * Total tagihan: barang + ongkos kirim.
     */
    public function total(): float
    {
        return $this->itemsTotal() + (float) $this->shipping_cost;
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Cari berdasarkan kode pesanan (ORD-00012 atau 12), nama, atau nomor pembeli.
     *
     * @param  Builder<Order>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $id = preg_match('/^(?:'.preg_quote(self::CODE_PREFIX, '/').')?0*(\d+)$/i', $term, $matches) ? (int) $matches[1] : null;

        $query->where(fn (Builder $query) => $query
            ->where('customer_name', 'like', $like)
            ->orWhere('customer_phone', 'like', $like)
            ->when($id, fn (Builder $query, int $id) => $query->orWhereKey($id)));
    }

    /**
     * Ubah status pesanan beserta efeknya ke stok, dalam satu transaksi. Pesanan dikunci agar
     * dua admin yang mengonfirmasi bersamaan tidak memotong stok dua kali; produk dikunci
     * berurutan menurut id agar tidak saling menunggu (deadlock).
     *
     * @throws ValidationException bila status tidak boleh dituju atau stok tidak cukup.
     */
    public function changeStatus(OrderStatus $status, ?User $user): void
    {
        DB::transaction(function () use ($status, $user): void {
            $locked = static::query()->lockForUpdate()->findOrFail($this->id);

            if (! $locked->status->canTransitionTo($status)) {
                throw ValidationException::withMessages([
                    'status' => "Pesanan berstatus \"{$locked->status->label()}\" tidak bisa diubah menjadi \"{$status->label()}\".",
                ]);
            }

            $items = $this->items()->get()->sortBy('product_id');
            $movement = ['user_id' => $user?->id, 'order_id' => $this->id, 'note' => "Pesanan {$this->code}"];

            if ($status === OrderStatus::Confirmed) {
                foreach ($items as $item) {
                    if ($item->product === null) {
                        throw ValidationException::withMessages([
                            'status' => "Produk \"{$item->product_name}\" sudah dihapus. Ubah pesanan terlebih dahulu.",
                        ]);
                    }

                    try {
                        $item->product->adjustStock(-$item->quantity, StockMovementReason::SoldViaWhatsapp, $movement);
                    } catch (InsufficientStockException $exception) {
                        throw ValidationException::withMessages([
                            'status' => "Stok \"{$item->product_name}\" tidak cukup: dipesan {$item->quantity}, tersisa {$exception->product->stock}.",
                        ]);
                    }
                }
            }

            if ($status === OrderStatus::Cancelled && $locked->status->holdsStock()) {
                // Produk yang sudah dihapus tidak punya stok untuk dikembalikan.
                foreach ($items->filter(fn (OrderItem $item) => $item->product !== null) as $item) {
                    $item->product->adjustStock($item->quantity, StockMovementReason::OrderCancelled, $movement);
                }
            }

            $locked->update(['status' => $status]);
            $this->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
