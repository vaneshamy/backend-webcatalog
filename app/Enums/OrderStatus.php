<?php

namespace App\Enums;

/**
 * Alur pesanan WhatsApp: Baru → Dikonfirmasi → Selesai, atau Dibatalkan.
 * Stok berkurang saat pesanan dikonfirmasi dan kembali bila pesanan terkonfirmasi dibatalkan.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Baru',
            self::Confirmed => 'Dikonfirmasi',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /**
     * Status tujuan yang boleh dipilih dari status ini.
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->nextStatuses(), true);
    }

    /**
     * Stok sudah dipotong untuk pesanan dengan status ini.
     */
    public function holdsStock(): bool
    {
        return in_array($this, [self::Confirmed, self::Completed], true);
    }
}
