<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateScheduleSessionRequest;
use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\ScheduleSession;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ScheduleSessionController extends Controller
{
    public function toggle(
        Request $request,
        int $scheduleId,
        int $weekNo
    ): RedirectResponse|JsonResponse {
        [$session, $siblings] = $this->findAuthorizedSession($request, $scheduleId, $weekNo);
        [$courseName, $classCode, $dateFormatted] = $this->resolveSessionDisplay($session, $siblings);

        if ($request->has('is_active')) {
            $targetActive = $request->boolean('is_active');
        } else {
            $targetActive = ! $session->is_active;
        }

        if (! $targetActive) {
            $request->validate([
                'note' => ['nullable', 'string', 'max:100'],
            ]);

            $note = $request->input('note');
            if (! $note) {
                $note = 'Kuliah diliburkan.';
            }

            foreach ($siblings as $sib) {
                $sib->update([
                    'is_active' => false,
                    'note' => $note,
                ]);
            }

            ActivityLog::record(
                $request->user()->id,
                'cancel_session',
                'schedule_session',
                "{$scheduleId}-{$weekNo}",
                "Meliburkan pertemuan ke-{$weekNo} {$courseName} Kelas {$classCode} pada tanggal {$dateFormatted}. Catatan: {$note}",
                $request->ip()
            );

            $msg = "Pertemuan ke-{$weekNo} {$courseName} Kelas {$classCode} pada {$dateFormatted} berhasil diliburkan.";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'is_active' => false,
                    'note' => $note,
                    'schedule_ids' => $siblings->pluck('schedule_id')->values(),
                    'week_no' => $weekNo,
                    'message' => $msg,
                ]);
            }

            return back()->with('success', $msg);
        }

        $conflictMessage = $session->findConflict();
        if ($conflictMessage !== null) {
            $errMsg = "Tidak dapat mengaktifkan pertemuan ke-{$weekNo} {$courseName} Kelas {$classCode}: {$conflictMessage}";

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'is_active' => false,
                    'message' => $errMsg,
                ], 422);
            }

            return back()->withErrors(['error' => $errMsg]);
        }

        foreach ($siblings as $sib) {
            $sib->update([
                'is_active' => true,
                'note' => null,
            ]);
        }

        ActivityLog::record(
            $request->user()->id,
            'activate_session',
            'schedule_session',
            "{$scheduleId}-{$weekNo}",
            "Mengaktifkan kembali pertemuan ke-{$weekNo} {$courseName} Kelas {$classCode} pada tanggal {$dateFormatted}.",
            $request->ip()
        );

        $msg = "Pertemuan ke-{$weekNo} {$courseName} Kelas {$classCode} pada {$dateFormatted} berhasil diaktifkan kembali.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'is_active' => true,
                'note' => null,
                'schedule_ids' => $siblings->pluck('schedule_id')->values(),
                'week_no' => $weekNo,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function update(
        UpdateScheduleSessionRequest $request,
        int $scheduleId,
        int $weekNo
    ): RedirectResponse {
        [$session, $siblings] = $this->findAuthorizedSession($request, $scheduleId, $weekNo);
        [$courseName, $classCode, $dateFormatted] = $this->resolveSessionDisplay($session, $siblings);

        if ($request->boolean('clear_override')) {
            foreach ($siblings as $sib) {
                $defaultDate = $sib->defaultSessionDate();
                if (! $defaultDate) {
                    $defaultDate = $sib->session_date->toDateString();
                }
                $sib->update([
                    'session_date' => $defaultDate,
                    'room_id' => $sib->schedule->room_id,
                    'start_time' => $sib->schedule->start_time,
                    'end_time' => $sib->schedule->end_time,
                    'note' => null,
                ]);
            }

            ActivityLog::record(
                $request->user()->id,
                'reset_override',
                'schedule_session',
                "{$scheduleId}-{$weekNo}",
                "Reset override pertemuan ke-{$weekNo} {$courseName} Kelas {$classCode} ({$dateFormatted}) ke jadwal induk.",
                $request->ip()
            );

            return back()->with('success', "Override pertemuan ke-{$weekNo} {$courseName} Kelas {$classCode} ({$dateFormatted}) berhasil direset ke jadwal induk.");
        }

        if ($request->filled('session_date')) {
            $targetDate = $request->input('session_date');
        } else {
            $targetDate = $session->session_date->toDateString();
        }

        $targetRoomId = null;
        if ($request->filled('room_id')) {
            $targetRoomId = $request->input('room_id');
        }

        $targetStartTime = null;
        if ($request->filled('start_time')) {
            $targetStartTime = $request->input('start_time');
        }

        $targetEndTime = null;
        if ($request->filled('end_time')) {
            $targetEndTime = $request->input('end_time');
        }

        $note = null;
        if ($request->filled('note')) {
            $note = $request->input('note');
        }

        $conflict = $session->findConflict(
            $targetRoomId,
            $targetDate,
            $targetStartTime,
            $targetEndTime
        );

        if ($conflict !== null) {
            return back()->withErrors(['error' => $conflict])->withInput();
        }

        $formattedStartTime = ScheduleSession::padSeconds($targetStartTime);
        $formattedEndTime = ScheduleSession::padSeconds($targetEndTime);
        $originalDateStr = $session->session_date->toDateString();

        foreach ($siblings as $sib) {
            $sib->update([
                'session_date' => $targetDate,
                'room_id' => $targetRoomId ?? $sib->room_id,
                'start_time' => $formattedStartTime ?? $sib->start_time,
                'end_time' => $formattedEndTime ?? $sib->end_time,
                'note' => $note,
            ]);
        }

        $changeDesc = $this->buildOverrideLogDescription($originalDateStr, $targetDate, $targetRoomId, $targetStartTime, $targetEndTime, $note);

        ActivityLog::record(
            $request->user()->id,
            'override_session',
            'schedule_session',
            "{$scheduleId}-{$weekNo}",
            "Override pertemuan ke-{$weekNo} {$courseName} Kelas {$classCode} ({$dateFormatted}): {$changeDesc}",
            $request->ip()
        );

        return back()->with('success', "Override pertemuan ke-{$weekNo} {$courseName} Kelas {$classCode} ({$dateFormatted}) berhasil disimpan.");
    }

    private function findAuthorizedSession(Request $request, int $scheduleId, int $weekNo): array
    {
        $session = ScheduleSession::with(['schedule.course', 'schedule.lecturer', 'schedule.room', 'room'])
            ->where('schedule_id', $scheduleId)
            ->where('week_no', $weekNo)
            ->firstOrFail();

        $siblings = $session->combinedSessions();

        abort_unless(
            $request->user()?->canManageSchedule($session->schedule, $siblings->pluck('schedule')),
            403,
            'Anda hanya dapat mengubah jadwal mata kuliah yang Anda ajar sendiri.'
        );

        return [$session, $siblings];
    }

    private function resolveSessionDisplay(ScheduleSession $session, Collection $siblings): array
    {
        $primarySession = $session;
        $bestIsGabung = true;

        foreach ($siblings as $sib) {
            $name = '';
            if ($sib->schedule && $sib->schedule->course && $sib->schedule->course->name) {
                $name = $sib->schedule->course->name;
            }
            $isGabung = stripos($name, 'Gabung') !== false;

            if (! $isGabung && ($bestIsGabung || $sib->schedule_id < $primarySession->schedule_id)) {
                $primarySession = $sib;
                $bestIsGabung = false;
            } elseif ($bestIsGabung && $sib->schedule_id < $primarySession->schedule_id) {
                $primarySession = $sib;
            }
        }

        $courseName = 'Kuliah';
        $classCode = '';
        if ($primarySession->schedule) {
            $courseName = $primarySession->schedule->displayCourseName();
            if ($primarySession->schedule->class_code) {
                $classCode = $primarySession->schedule->class_code;
            }
        }
        $dateFormatted = $session->session_date->format('d/m/Y');

        return [$courseName, $classCode, $dateFormatted];
    }

    private function buildOverrideLogDescription(
        string $originalDate,
        string $targetDate,
        ?string $targetRoomId,
        ?string $targetStartTime,
        ?string $targetEndTime,
        ?string $note
    ): string {
        $parts = [];

        if ($targetDate !== $originalDate) {
            $newDate = Carbon::parse($targetDate);
            $dayName = $newDate->locale('id')->isoFormat('dddd');
            $parts[] = "hari/tanggal → {$dayName}, {$newDate->format('d/m/Y')}";
        }
        if ($targetRoomId) {
            $newRoom = Room::find($targetRoomId);
            $newRoomName = $targetRoomId;
            if ($newRoom && $newRoom->name) {
                $newRoomName = $newRoom->name;
            }
            $parts[] = "ruangan → {$newRoomName}";
        }
        if ($targetStartTime && $targetEndTime) {
            $parts[] = "waktu → {$targetStartTime}–{$targetEndTime}";
        }
        if ($note) {
            $parts[] = "Catatan: {$note}";
        }

        if (! empty($parts)) {
            return implode(', ', $parts);
        }

        return 'Perubahan override disimpan.';
    }
}
