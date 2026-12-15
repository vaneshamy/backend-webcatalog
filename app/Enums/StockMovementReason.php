<?php

namespace App\Enums;

/**
 * Alasan perubahan stok. Setiap alasan menentukan arah yang diizinkan:
 * hanya menambah, hanya mengurangi, atau keduanya (koreksi stok opname).
 */
enum StockMovementReason: string
{
    /** Dicatat otomatis saat produk dibuat; tidak bisa dipilih admin. */
    case InitialStock = 'initial';
    case Restock = 'restock';
    case CustomerReturn = 'return';
    /** Dicatat otomatis saat pesanan dikonfirmasi; tidak bisa dipilih admin. */
    case SoldViaWhatsapp = 'sold';
    case DamagedOrLost = 'damaged';
    case StockOpname = 'opname';
    /** Dicatat otomatis saat pesanan yang sudah dikonfirmasi dibatalkan; tidak bisa dipilih admin. */
    case OrderCancelled = 'order_cancelled';

    public function label(): string
    {
        return match ($this) {
            self::InitialStock => 'Stok awal',
            self::Restock => 'Restock supplier',
            self::CustomerReturn => 'Retur dari pembeli',
            self::SoldViaWhatsapp => 'Terjual via WhatsApp',
            self::DamagedOrLost => 'Rusak / hilang',
            self::StockOpname => 'Koreksi stok opname',
            self::OrderCancelled => 'Pesanan dibatalkan',
        };
    }

    public function allowsIncrease(): bool
    {
        return in_array($this, [self::Restock, self::CustomerReturn, self::StockOpname, self::OrderCancelled], true);
    }

    public function allowsDecrease(): bool
    {
        return in_array($this, [self::SoldViaWhatsapp, self::DamagedOrLost, self::StockOpname], true);
    }

    /**
     * Alasan yang membentuk angka penjualan: terjual (negatif) dikurangi pesanan yang dibatalkan (positif).
     *
     * @return list<string>
     */
    public static function salesValues(): array
    {
        return [self::SoldViaWhatsapp->value, self::OrderCancelled->value];
    }

    /**
     * Alasan yang boleh dipilih admin lewat dialog Ubah Stok. Penjualan dicatat lewat pesanan,
     * sehingga stok yang sama tidak terpotong dua kali.
     *
     * @return list<self>
     */
    public static function selectable(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $reason) => ! in_array($reason, [self::InitialStock, self::SoldViaWhatsapp, self::OrderCancelled], true),
        ));
    }
}
