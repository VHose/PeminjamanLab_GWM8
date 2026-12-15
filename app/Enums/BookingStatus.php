<?php

namespace App\Enums;

enum BookingStatus: int
{
    case PENDING_KAPRODI = 0;
    case PENDING_KALAB = 1;
    case APPROVED = 2;
    case REJECTED = 3;
    case CANCELLED = 4;

    public function label(): string
    {
        return match ($this) {
            self::PENDING_KAPRODI => 'Menunggu Kaprodi',
            self::PENDING_KALAB => 'Menunggu Kalab',
            self::APPROVED => 'Diterima',
            self::REJECTED => 'Ditolak',
            self::CANCELLED => 'Dibatalkan',
        };
    }
}
