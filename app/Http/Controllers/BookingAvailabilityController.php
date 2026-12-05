<?php

namespace App\Http\Controllers;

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
        ]);

        $roomId = (string) $data['room_id'];
        $date = Carbon::parse($data['date']);

        return response()->json([
            'unavailable' => BookingDetail::unavailableRangesForDate($roomId, $date)->values(),
            'pending' => BookingDetail::pendingRangesForDate($roomId, $date)->values(),
        ]);
    }
}
