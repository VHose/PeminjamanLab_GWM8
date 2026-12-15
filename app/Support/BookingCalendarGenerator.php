<?php

namespace App\Support;

use App\Enums\BookingDetailStatus;
use App\Models\Booking;
use App\Models\BookingDetail;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BookingCalendarGenerator
{
    public const TIMEZONE = 'Asia/Jakarta';

    public static function approvedDetails(Booking $booking): Collection
    {
        $booking->loadMissing(['details.room']);

        return $booking->details
            ->filter(fn (BookingDetail $dt): bool => $dt->statusValue() === BookingDetailStatus::APPROVED->value)
            ->sortBy(fn (BookingDetail $dt): string => $dt->booking_date->toDateString().' '.$dt->start_time)
            ->values();
    }

    public static function googleCalendarUrl(Booking $booking, BookingDetail $detail): string
    {
        $start = Carbon::parse($detail->booking_date->toDateString().' '.$detail->start_time, self::TIMEZONE);
        $end = Carbon::parse($detail->booking_date->toDateString().' '.$detail->end_time, self::TIMEZONE);

        $roomLabel = $detail->room ? $detail->room->labelWithCapacity() : (string) $detail->room_id;
        $title = "Peminjaman Lab {$detail->room_id}: {$booking->purpose}";
        $location = "Lab {$roomLabel}, GWM Lantai 8";
        $details = implode("\n", [
            "ID Peminjaman: #{$booking->id}",
            "PIC: {$booking->requester_name}",
            "Tujuan: {$booking->purpose}",
            "Ruangan: {$roomLabel}",
        ]);

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $title,
            'dates' => $start->format('Ymd\THis').'/'.$end->format('Ymd\THis'),
            'ctz' => self::TIMEZONE,
            'details' => $details,
            'location' => $location,
        ]);
    }
}
