<?php

namespace App\Exceptions;

use App\Models\Product;
use RuntimeException;

/**
 * Stok produk tidak cukup untuk pengurangan yang diminta. `$product` berisi stok terkini
 * (sudah dikunci di transaksi yang sama).
 */
class InsufficientStockException extends RuntimeException
{
    public function __construct(public readonly Product $product, public readonly int $requested)
    {
        parent::__construct("Stok {$product->name} tidak cukup. Stok saat ini {$product->stock}.");
    }
}
