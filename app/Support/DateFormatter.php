<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class DateFormatter
{
    private const SHORT_MONTHS = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    private const FULL_MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    private const FULL_DAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    public static function monthName(int $month): string
    {
        return self::FULL_MONTHS[$month] ?? '';
    }

    public static function shortDate(CarbonInterface|string|null $date, bool $withYear = true): string
    {
        $dt = self::toCarbon($date);
        if ($dt === null) {
            return '-';
        }

        $month = self::SHORT_MONTHS[$dt->month] ?? $dt->format('M');
        if ($withYear) {
            return "{$dt->day} {$month} {$dt->year}";
        }

        return "{$dt->day} {$month}";
    }

    public static function shortDateTime(
        CarbonInterface|string|null $date,
        bool $withYear = true,
        bool $withSeconds = false
    ): string {
        $dt = self::toCarbon($date);
        if ($dt === null) {
            return '-';
        }

        $timeFormat = $withSeconds ? 'H:i:s' : 'H:i';
        $datePart = self::shortDate($dt, $withYear);

        if ($withYear) {
            return "{$datePart}, {$dt->format($timeFormat)}";
        }

        return "{$datePart} {$dt->format($timeFormat)}";
    }

    public static function fullDate(CarbonInterface|string|null $date, bool $withDay = false): string
    {
        $dt = self::toCarbon($date);
        if ($dt === null) {
            return '-';
        }

        $month = self::FULL_MONTHS[$dt->month] ?? $dt->format('F');
        $base = "{$dt->day} {$month} {$dt->year}";

        if ($withDay) {
            $dayName = self::FULL_DAYS[$dt->dayOfWeekIso] ?? $dt->format('l');

            return "{$dayName}, {$base}";
        }

        return $base;
    }

    private static function toCarbon(CarbonInterface|string|null $date): ?CarbonInterface
    {
        if ($date === null || $date === '') {
            return null;
        }

        if ($date instanceof CarbonInterface) {
            return $date;
        }

        return Carbon::parse($date);
    }
}
