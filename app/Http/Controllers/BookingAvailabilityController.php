<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingDetail;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingAvailabilityController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'room_id' => 'required|exists:room,id',
            'date' => 'required|date',
            'exclude_booking_id' => 'nullable|integer|min:1',
        ]);

        $roomId = (string) $data['room_id'];
        $date = Carbon::parse($data['date']);

        $excludeBookingId = null;
        if (! empty($data['exclude_booking_id']) && $request->user()) {
            $owned = Booking::where('id', (int) $data['exclude_booking_id'])
                ->where('user_id', $request->user()->id)
                ->exists();
            if ($owned) {
                $excludeBookingId = (int) $data['exclude_booking_id'];
            }
        }

        return response()->json([
            'unavailable' => BookingDetail::unavailableRangesForDate($roomId, $date, $excludeBookingId)->values(),
            'pending' => BookingDetail::pendingRangesForDate($roomId, $date)->values(),
        ]);
    }
}
