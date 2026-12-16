<?php

namespace App\Enums;

/**
 * Jenis varian produk. Varian hanya pilihan untuk pembeli: stok & harga tetap per produk.
 */
enum ProductVariantType: string
{
    /** Model/tipe; boleh ditautkan ke salah satu foto galeri. */
    case Model = 'model';
    /** Warna dengan swatch (kode hex). */
    case Color = 'color';

    public function label(): string
    {
        return match ($this) {
            self::Model => 'Model',
            self::Color => 'Warna',
        };
    }
}
