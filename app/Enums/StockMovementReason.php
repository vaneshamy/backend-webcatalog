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
    case SoldViaWhatsapp = 'sold';
    case DamagedOrLost = 'damaged';
    case StockOpname = 'opname';

    public function label(): string
    {
        return match ($this) {
            self::InitialStock => 'Stok awal',
            self::Restock => 'Restock supplier',
            self::CustomerReturn => 'Retur dari pembeli',
            self::SoldViaWhatsapp => 'Terjual via WhatsApp',
            self::DamagedOrLost => 'Rusak / hilang',
            self::StockOpname => 'Koreksi stok opname',
        };
    }

    public function allowsIncrease(): bool
    {
        return in_array($this, [self::Restock, self::CustomerReturn, self::StockOpname], true);
    }

    public function allowsDecrease(): bool
    {
        return in_array($this, [self::SoldViaWhatsapp, self::DamagedOrLost, self::StockOpname], true);
    }

    /**
     * Alasan yang boleh dipilih admin lewat dialog Ubah Stok.
     *
     * @return list<self>
     */
    public static function selectable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $reason) => $reason !== self::InitialStock));
    }
}
