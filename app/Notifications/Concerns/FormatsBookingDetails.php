<?php

namespace App\Notifications\Concerns;

trait FormatsBookingDetails
{
    protected function formatBookingDetailTime($detail): string
    {
        return $detail->start_datetime->format('d/m/Y H:i') . ' - ' . $detail->end_datetime->format('H:i');
    }

    protected function resolveRoomDisplayName($detail): string
    {
        if (! $detail->room) {
            return 'Ruangan';
        }

        if ($detail->room->name) {
            return $detail->room->name;
        }

        return $detail->room->code;
    }
}
