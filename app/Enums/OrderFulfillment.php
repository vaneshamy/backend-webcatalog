<?php

namespace App\Enums;

/**
 * Cara pembeli menerima barang. Ambil sendiri di gudang tidak dikenai ongkos kirim.
 */
enum OrderFulfillment: string
{
    case Delivery = 'delivery';
    case Pickup = 'pickup';

    public function label(): string
    {
        return match ($this) {
            self::Delivery => 'Diantar',
            self::Pickup => 'Ambil sendiri',
        };
    }
}
