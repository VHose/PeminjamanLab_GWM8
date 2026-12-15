<?php

namespace App\Support;

use App\Enums\BookingDetailStatus;
use App\Models\ActivityLog;
use App\Models\BookingDetail;
use App\Models\Period;
use App\Models\Room;
use App\Models\ScheduleSession;
use Carbon\Carbon;
use Illuminate\Http\Request;

class RoomUsageReportBuilder
{
    public const DAILY_OPERATING_HOURS = 15.0;

    public static function buildFromRequest(Request $request): array
    {
        $allPeriods = Period::with('holidays')->orderByDesc('start_date')->get();
        $activePeriod = $allPeriods->firstWhere('is_active', true) ?? $allPeriods->first();

        $periodIdParam = $request->query('period_id');
        $selectedPeriod = null;
        if ($periodIdParam !== null && $periodIdParam !== '') {
            $selectedPeriod = $allPeriods->firstWhere('id', (int) $periodIdParam);
        } elseif (! $request->filled('date_from') && ! $request->filled('date_to')) {
            $selectedPeriod = $activePeriod;
        }

        $dateFromStr = (string) $request->query('date_from', '');
        $dateToStr = (string) $request->query('date_to', '');

        if ($dateFromStr === '' || $dateToStr === '') {
            if ($selectedPeriod) {
                $dateFromStr = $dateFromStr !== '' ? $dateFromStr : $selectedPeriod->start_date->toDateString();
                $dateToStr = $dateToStr !== '' ? $dateToStr : $selectedPeriod->end_date->toDateString();
            } else {
                $dateFromStr = $dateFromStr !== '' ? $dateFromStr : now()->startOfMonth()->toDateString();
                $dateToStr = $dateToStr !== '' ? $dateToStr : now()->endOfMonth()->toDateString();
            }
        }

        $startDate = Carbon::parse($dateFromStr)->startOfDay();
        $endDate = Carbon::parse($dateToStr)->startOfDay();
        if ($endDate->lt($startDate)) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $dateFrom = $startDate->toDateString();
        $dateTo = $endDate->toDateString();

        $allRooms = Room::where('is_active', true)->orderBy('id')->get();
        $selectedRoomId = (string) $request->query('room_id', '');
        $targetRooms = $selectedRoomId !== ''
            ? $allRooms->where('id', $selectedRoomId)->values()
            : $allRooms->values();

        $holidayMap = $selectedPeriod ? $selectedPeriod->holidayNotesByDate() : [];
        $operatingDays = self::countOperatingDays($startDate, $endDate, $holidayMap);
        $availableHoursPerRoom = round($operatingDays * self::DAILY_OPERATING_HOURS, 2);

        $roomStats = [];
        foreach ($targetRooms as $room) {
            $roomStats[$room->id] = [
                'room_id' => $room->id,
                'room_name' => $room->name,
                'capacity' => (int) $room->capacity,
                'label' => $room->labelWithCapacity(),
                'lecture_sessions' => 0,
                'lecture_hours' => 0.0,
                'approved_bookings' => 0,
                'booking_hours' => 0.0,
                'pending_bookings' => 0,
                'rejected_bookings' => 0,
                'total_used_hours' => 0.0,
                'available_hours' => $availableHoursPerRoom,
                'utilization_pct' => 0.0,
            ];
        }

        $sessions = ScheduleSession::with('schedule')
            ->where('is_active', true)
            ->whereDate('session_date', '>=', $dateFrom)
            ->whereDate('session_date', '<=', $dateTo)
            ->get();

        foreach ($sessions as $session) {
            $effRoom = (string) $session->effectiveRoomId();
            if (! isset($roomStats[$effRoom])) {
                continue;
            }
            $hours = self::durationHours($session->effectiveStartTime(), $session->effectiveEndTime());
            $roomStats[$effRoom]['lecture_sessions']++;
            $roomStats[$effRoom]['lecture_hours'] += $hours;
        }

        $bookingDetailsQuery = BookingDetail::with(['booking.user', 'room'])
            ->whereDate('booking_date', '>=', $dateFrom)
            ->whereDate('booking_date', '<=', $dateTo)
            ->orderBy('booking_date')
            ->orderBy('start_time');

        if ($selectedRoomId !== '') {
            $bookingDetailsQuery->where('room_id', $selectedRoomId);
        }

        $bookingDetails = $bookingDetailsQuery->get();

        foreach ($bookingDetails as $detail) {
            $rId = (string) $detail->room_id;
            if (! isset($roomStats[$rId])) {
                continue;
            }

            $statusVal = $detail->statusValue();
            if ($statusVal === BookingDetailStatus::APPROVED->value) {
                $roomStats[$rId]['approved_bookings']++;
                $roomStats[$rId]['booking_hours'] += self::durationHours((string) $detail->start_time, (string) $detail->end_time);
            } elseif ($statusVal === BookingDetailStatus::PENDING->value) {
                $roomStats[$rId]['pending_bookings']++;
            } elseif ($statusVal === BookingDetailStatus::REJECTED->value) {
                $roomStats[$rId]['rejected_bookings']++;
            }
        }

        $totalLectureSessions = 0;
        $totalLectureHours = 0.0;
        $totalApprovedBookings = 0;
        $totalBookingHours = 0.0;
        $totalUsedHours = 0.0;
        $totalAvailableHours = 0.0;

        foreach ($roomStats as $rId => $stat) {
            $lectureH = round($stat['lecture_hours'], 2);
            $bookingH = round($stat['booking_hours'], 2);
            $usedH = round($lectureH + $bookingH, 2);
            $utilPct = $availableHoursPerRoom > 0
                ? round(min(100.0, ($usedH / $availableHoursPerRoom) * 100), 1)
                : 0.0;

            $roomStats[$rId]['lecture_hours'] = $lectureH;
            $roomStats[$rId]['booking_hours'] = $bookingH;
            $roomStats[$rId]['total_used_hours'] = $usedH;
            $roomStats[$rId]['utilization_pct'] = $utilPct;

            $totalLectureSessions += $stat['lecture_sessions'];
            $totalLectureHours += $lectureH;
            $totalApprovedBookings += $stat['approved_bookings'];
            $totalBookingHours += $bookingH;
            $totalUsedHours += $usedH;
            $totalAvailableHours += $availableHoursPerRoom;
        }

        $logs = ActivityLog::with('user.roles')
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->latest('created_at')
            ->take(2000)
            ->get();

        $summary = [
            'room_count' => count($roomStats),
            'operating_days' => $operatingDays,
            'total_lecture_sessions' => $totalLectureSessions,
            'total_lecture_hours' => round($totalLectureHours, 2),
            'total_approved_bookings' => $totalApprovedBookings,
            'total_booking_hours' => round($totalBookingHours, 2),
            'total_used_hours' => round($totalUsedHours, 2),
            'avg_utilization_pct' => $totalAvailableHours > 0
                ? round(min(100.0, ($totalUsedHours / $totalAvailableHours) * 100), 1)
                : 0.0,
        ];

        return [
            'allPeriods' => $allPeriods,
            'allRooms' => $allRooms,
            'selectedPeriod' => $selectedPeriod,
            'selectedRoomId' => $selectedRoomId,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'roomStats' => array_values($roomStats),
            'bookingDetails' => $bookingDetails,
            'logs' => $logs,
            'summary' => $summary,
        ];
    }

    private static function countOperatingDays(Carbon $startDate, Carbon $endDate, array $holidayMap): int
    {
        $days = 0;
        $cursor = $startDate->copy();
        while ($cursor->lte($endDate)) {
            $iso = $cursor->toDateString();
            if (! $cursor->isSunday() && ! isset($holidayMap[$iso])) {
                $days++;
            }
            $cursor->addDay();
        }

        return $days;
    }

    private static function durationHours(string $startTime, string $endTime): float
    {
        $startNorm = substr(trim($startTime), 0, 5);
        $endNorm = substr(trim($endTime), 0, 5);
        if (! str_contains($startNorm, ':') || ! str_contains($endNorm, ':')) {
            return 0.0;
        }

        [$sh, $sm] = array_map('intval', explode(':', $startNorm));
        [$eh, $em] = array_map('intval', explode(':', $endNorm));
        $minutes = (($eh * 60) + $em) - (($sh * 60) + $sm);

        return $minutes > 0 ? round($minutes / 60, 2) : 0.0;
    }
}
