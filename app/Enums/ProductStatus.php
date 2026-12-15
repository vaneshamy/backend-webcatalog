<?php

namespace App\Enums;

/**
 * Status publikasi produk. Hanya Published yang tampil di katalog publik.
 */
enum ProductStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
