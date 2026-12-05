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
    /**
     * Meliburkan atau mengaktifkan kembali satu pertemuan kuliah beserta kelas gabungannya.
     */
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

            $note = $request->input('note') ?: 'Kuliah diliburkan.';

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

        // Aktifkan kembali: wajib bebas bentrok dengan peminjaman atau kuliah lain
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

    /**
     * Memperbarui override ruangan dan/atau waktu untuk satu sesi pertemuan kuliah (beserta kelas gabungannya).
     */
    public function update(
        UpdateScheduleSessionRequest $request,
        int $scheduleId,
        int $weekNo
    ): RedirectResponse {
        [$session, $siblings] = $this->findAuthorizedSession($request, $scheduleId, $weekNo);
        [$courseName, $classCode, $dateFormatted] = $this->resolveSessionDisplay($session, $siblings);

        if ($request->boolean('clear_override')) {
            foreach ($siblings as $sib) {
                $defaultDate = $sib->defaultSessionDate() ?? $sib->session_date->toDateString();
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

        $targetDate = $request->filled('session_date')
            ? $request->input('session_date')
            : $session->session_date->toDateString();
        $targetRoomId = $request->filled('room_id') ? $request->input('room_id') : null;
        $targetStartTime = $request->filled('start_time') ? $request->input('start_time') : null;
        $targetEndTime = $request->filled('end_time') ? $request->input('end_time') : null;
        $note = $request->filled('note') ? $request->input('note') : null;

        $conflict = $session->findConflict(
            $targetRoomId,
            $targetDate,
            $targetStartTime,
            $targetEndTime
        );

        if ($conflict !== null) {
            return back()->withErrors(['error' => $conflict])->withInput();
        }

        $formattedStartTime = $this->padSeconds($targetStartTime);
        $formattedEndTime = $this->padSeconds($targetEndTime);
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
        // Utamakan mata kuliah induk yang tidak berlabel "Gabung" untuk judul notifikasi/log
        $primarySession = $session;
        $bestIsGabung = true;

        foreach ($siblings as $sib) {
            $name = $sib->schedule?->course?->name ?? '';
            $isGabung = stripos($name, 'Gabung') !== false;

            if (! $isGabung && ($bestIsGabung || $sib->schedule_id < $primarySession->schedule_id)) {
                $primarySession = $sib;
                $bestIsGabung = false;
            } elseif ($bestIsGabung && $sib->schedule_id < $primarySession->schedule_id) {
                $primarySession = $sib;
            }
        }

        $courseName = $primarySession->schedule?->displayCourseName() ?? 'Kuliah';
        $classCode = $primarySession->schedule?->class_code ?? '';
        $dateFormatted = $session->session_date->format('d/m/Y');

        return [$courseName, $classCode, $dateFormatted];
    }

    private function padSeconds(?string $time): ?string
    {
        if (! $time) {
            return null;
        }

        return strlen($time) === 5 ? $time . ':00' : $time;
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
            $newRoomName = Room::find($targetRoomId)?->name ?? $targetRoomId;
            $parts[] = "ruangan → {$newRoomName}";
        }
        if ($targetStartTime && $targetEndTime) {
            $parts[] = "waktu → {$targetStartTime}–{$targetEndTime}";
        }
        if ($note) {
            $parts[] = "Catatan: {$note}";
        }

        return ! empty($parts) ? implode(', ', $parts) : 'Perubahan override disimpan.';
    }
}
