<?php

namespace App\Http\Controllers;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Http\Middleware\EnsureVisitorApproved;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingAttachment;
use App\Models\BookingDetail;
use App\Models\Period;
use App\Models\Room;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $allPeriods = Period::orderByDesc('start_date')->get();
        $activePeriodId = Period::activeId() ?? $allPeriods->first()?->id;
        $defaultPeriodId = $request->has('period_id')
            ? (string) $request->input('period_id')
            : (string) ($activePeriodId ?? '');
        $rooms = Room::where('is_active', true)->orderBy('id')->get();

        $search = $request->input('search');
        $status = $request->input('status');
        $periodId = $request->input('period_id');
        $roomId = $request->input('room_id');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        $detailsOrder = function ($dq): void {
            $dq->orderBy('booking_date')->orderBy('start_time')->with('room');
        };

        if ($request->user()->isInternal()) {
            $query = Booking::with(['details' => $detailsOrder, 'user', 'attachments'])->withCount('attachments');
        } else {
            $query = $request->user()->bookings()->with(['details' => $detailsOrder, 'attachments'])->withCount('attachments');
        }

        if ($periodId) {
            $period = Period::find($periodId);
            if ($period) {
                $query->whereHas('details', function ($dq) use ($period) {
                    $dq->whereBetween('booking_date', [$period->start_date, $period->end_date]);
                });
            }
        }

        if ($roomId) {
            $query->whereHas('details', function ($dq) use ($roomId) {
                $dq->where('room_id', $roomId);
            });
        }

        if ($dateFrom) {
            $query->whereHas('details', function ($dq) use ($dateFrom) {
                $dq->where('booking_date', '>=', $dateFrom);
            });
        }

        if ($dateTo) {
            $query->whereHas('details', function ($dq) use ($dateTo) {
                $dq->where('booking_date', '<=', $dateTo);
            });
        }

        if ($status !== null && $status !== '') {
            if ($status === 'done') {
                $query->whereIn('status', [BookingStatus::APPROVED->value, BookingStatus::REJECTED->value]);
            } elseif ((int) $status === BookingStatus::APPROVED->value) {
                $query->whereHas('details', function ($dq) {
                    $dq->where('status', BookingDetailStatus::APPROVED->value);
                });
            } elseif ((int) $status === BookingStatus::REJECTED->value) {
                $query->where(function ($sq) {
                    $sq->where('status', BookingStatus::REJECTED->value)
                       ->orWhereHas('details', function ($dq) {
                           $dq->where('status', BookingDetailStatus::REJECTED->value);
                       });
                });
            } else {
                $query->where('status', (int) $status);
            }
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('pic_name', 'like', "%{$search}%")
                  ->orWhere('purpose', 'like', "%{$search}%")
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                  })
                  ->orWhereHas('details.room', function ($rq) use ($search) {
                      $rq->where('name', 'like', "%{$search}%")
                        ->orWhere('id', 'like', "%{$search}%");
                  });
            });
        }

        $bookings = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('bookings.index', compact(
            'bookings',
            'allPeriods',
            'defaultPeriodId',
            'rooms',
            'periodId',
            'roomId',
            'status',
            'dateFrom',
            'dateTo',
            'search'
        ));
    }

    public function create(): View|RedirectResponse
    {
        $redirect = $this->visitorAccessRedirect(request()->user());
        if ($redirect) {
            return $redirect;
        }

        $rooms = Room::where('is_active', true)->orderBy('id')->get();

        return view('bookings.create', compact('rooms'));
    }

    public function show(Booking $booking): View
    {
        $user = request()->user();
        $isApprover = $user->hasRole('Kepala_Prodi', 'Kepala_Lab');
        if (! $user->isInternal() && ! $isApprover && $booking->user_id !== $user->id) {
            abort(403);
        }

        $booking->load(['details.room', 'user', 'attachments']);

        if ($booking->status instanceof BookingStatus) {
            $statusVal = $booking->status->value;
        } else {
            $statusVal = (int) $booking->status;
        }
        $canApproveKaprodi = $user->hasRole('Kepala_Prodi') && $statusVal === BookingStatus::PENDING_KAPRODI->value;
        $canApproveKalab = $user->hasRole('Kepala_Lab') && $statusVal === BookingStatus::PENDING_KALAB->value;

        $detailMeta = [];

        foreach ($booking->details as $dt) {
            if ($dt->status instanceof BookingDetailStatus) {
                $dStatusVal = $dt->status->value;
            } else {
                $dStatusVal = (int) $dt->status;
            }
            $isPending = $dStatusVal === BookingDetailStatus::PENDING->value;

            $lock = null;
            $isAvail = true;
            $queuePos = null;
            if ($isPending) {
                $lock = $dt->blockingQueueLock();
                $isAvail = BookingDetail::isSlotAvailable($dt->room_id, $dt->start_datetime, $dt->end_datetime);
                $queuePos = $dt->pendingQueuePosition();
            }

            $detailMeta[$dt->getRouteKey()] = [
                'lock' => $lock,
                'is_available' => $isAvail,
                'queue_position' => $queuePos,
                'can_approve' => $isPending && $lock === null && $isAvail,
            ];
        }

        return view('bookings.show', compact('booking', 'canApproveKaprodi', 'canApproveKalab', 'detailMeta'));
    }

    public function change(Booking $booking): View|RedirectResponse
    {
        $user = request()->user();
        $redirect = $this->visitorAccessRedirect($user);
        if ($redirect) {
            return $redirect;
        }

        $canChange = $booking->canBeChangedBy($user);

        abort_unless($canChange, 403, 'Perubahan jadwal hanya bisa diajukan paling lambat H-2 (atau sebelum waktu kegiatan untuk internal).');

        $rooms = Room::where('is_active', true)->orderBy('id')->get();

        return view('bookings.change', compact('booking', 'rooms'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $redirect = $this->visitorAccessRedirect($user);
        if ($redirect) {
            return $redirect;
        }

        $data = $this->validateBookingPayload($request, false);
        $isInternal = $user->isInternal();
        $bypassApproval = $user->hasRole('Staf_Lab', 'Kepala_Lab', 'Admin');

        $this->validateRequestedSlots($data['slots'], $isInternal, null);

        $validFile = $this->extractAttachment($request);
        [$bookingStatus, $detailStatus] = $this->determineInitialStatuses(false, $isInternal, $bypassApproval, $data['slots']);

        $booking = DB::transaction(function () use ($request, $user, $data, $validFile, $bookingStatus, $detailStatus) {
            foreach ($data['slots'] as $slot) {
                $start = Carbon::parse("{$slot['date']} {$slot['start']}");
                $end = Carbon::parse("{$slot['date']} {$slot['end']}");

                BookingDetail::lockRoomDate($slot['room_id'], $slot['date']);

                if (! BookingDetail::isSlotAvailable($slot['room_id'], $start, $end)) {
                    throw ValidationException::withMessages([
                        'slots' => "Ruangan {$slot['room_id']} pada tanggal {$slot['date']} ({$slot['start']} - {$slot['end']}) sudah terisi oleh jadwal kuliah atau peminjaman lain.",
                    ]);
                }
            }

            $booking = Booking::create([
                'user_id' => $user->id,
                'pic_name' => $data['pic_name'],
                'pic_phone' => $data['pic_phone'] ?? null,
                'purpose' => $data['purpose'],
                'status' => $bookingStatus,
                'decision_note' => null,
            ]);

            foreach ($data['slots'] as $slot) {
                BookingDetail::create([
                    'booking_id' => $booking->id,
                    'room_id' => $slot['room_id'],
                    'booking_date' => $slot['date'],
                    'start_time' => $slot['start'] . ':00',
                    'end_time' => $slot['end'] . ':00',
                    'status' => $detailStatus,
                ]);
            }

            if ($validFile) {
                $originalName = mb_substr($validFile->getClientOriginalName(), 0, 100);
                $storedPath = $validFile->store('booking_attachments', 'local');

                BookingAttachment::create([
                    'booking_id' => $booking->id,
                    'original_name' => $originalName,
                    'stored_path' => $storedPath,
                    'created_at' => now(),
                ]);
            }

            $this->recordSubmissionLog($request, $user, $booking, $data, false, $validFile !== null);

            return $booking;
        });

        if ($booking->status === BookingStatus::APPROVED) {
            $booking->notifyFinalResult();
        } else {
            $booking->notifyNewSubmission();
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('success', $this->buildSubmissionSuccessMessage($booking, false));
    }

    public function update(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();
        $redirect = $this->visitorAccessRedirect($user);
        if ($redirect) {
            return $redirect;
        }

        abort_unless(
            $booking->canBeChangedBy($user),
            403,
            'Perubahan jadwal hanya bisa diajukan paling lambat H-2 (atau sebelum waktu kegiatan untuk internal).'
        );

        $this->applyChangeDefaults($request, $booking, $user);

        $data = $this->validateBookingPayload($request, true);
        $isInternal = $user->isInternal();
        $bypassApproval = $user->hasRole('Staf_Lab', 'Kepala_Lab', 'Admin');

        $this->validateRequestedSlots($data['slots'], $isInternal, $booking->id);

        [$bookingStatus, $detailStatus] = $this->determineInitialStatuses(true, $isInternal, $bypassApproval, $data['slots']);

        DB::transaction(function () use ($request, $user, $booking, $data, $bookingStatus, $detailStatus): void {
            foreach ($data['slots'] as $slot) {
                $start = Carbon::parse("{$slot['date']} {$slot['start']}");
                $end = Carbon::parse("{$slot['date']} {$slot['end']}");

                BookingDetail::lockRoomDate($slot['room_id'], $slot['date']);

                if (! BookingDetail::isSlotAvailable($slot['room_id'], $start, $end, $booking->id)) {
                    throw ValidationException::withMessages([
                        'slots' => "Ruangan {$slot['room_id']} pada tanggal {$slot['date']} ({$slot['start']} - {$slot['end']}) sudah terisi oleh jadwal kuliah atau peminjaman lain.",
                    ]);
                }
            }

            $booking->details()->delete();

            foreach ($data['slots'] as $slot) {
                BookingDetail::create([
                    'booking_id' => $booking->id,
                    'room_id' => $slot['room_id'],
                    'booking_date' => $slot['date'],
                    'start_time' => $slot['start'] . ':00',
                    'end_time' => $slot['end'] . ':00',
                    'status' => $detailStatus,
                ]);
            }

            $booking->update([
                'pic_name' => $data['pic_name'],
                'pic_phone' => $data['pic_phone'] ?? null,
                'purpose' => $data['purpose'],
                'status' => $bookingStatus,
                'decision_note' => $data['notes'],
            ]);

            $this->recordSubmissionLog($request, $user, $booking, $data, true, false);
        });

        $booking->refresh();
        if ($booking->status === BookingStatus::APPROVED) {
            $booking->notifyFinalResult();
        } else {
            $booking->notifyRescheduleSubmission();
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('success', $this->buildSubmissionSuccessMessage($booking, true));
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();
        if ((string) $booking->user_id !== (string) $user->id) {
            abort(403, 'Hanya peminjam yang bersangkutan yang dapat membatalkan peminjaman ini.');
        }

        $firstDetail = $booking->earliestDetail();
        if ($firstDetail) {
            $firstStart = Carbon::parse($firstDetail->booking_date->toDateString() . ' ' . $firstDetail->start_time);
            if ($firstStart->lt(now())) {
                abort(403, 'Peminjaman tidak dapat dibatalkan karena waktu kegiatan telah dimulai.');
            }
            if (
                ! $user->isInternal()
                && $booking->status === BookingStatus::APPROVED
                && $booking->isWithinVisitorH2Window($firstDetail)
            ) {
                abort(403, 'Pembatalan mandiri untuk peminjaman yang disetujui hanya diperbolehkan paling lambat H-2.');
            }
        }

        $request->validate([
            'reason' => ['nullable', 'string', 'max:150'],
        ]);

        $booking->update([
            'status' => BookingStatus::CANCELLED,
            'decision_note' => $request->input('reason', 'Dibatalkan oleh peminjam.'),
        ]);

        $booking->details()->update(['status' => BookingDetailStatus::CANCELLED]);

        ActivityLog::record(
            $user->id,
            'cancel',
            'booking',
            $booking->id,
            "Membatalkan peminjaman #{$booking->id}.",
            $request->ip()
        );

        return back()->with('success', 'Peminjaman berhasil dibatalkan.');
    }

    public function showAttachment(Request $request, Booking $booking, BookingAttachment $attachment)
    {
        $user = $request->user();
        if ($booking->user_id !== $user->id && ! $user->isInternal()) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat berkas ini.');
        }

        if ((int) $attachment->booking_id !== (int) $booking->id) {
            abort(404);
        }

        if (! Storage::disk('local')->exists($attachment->path)) {
            abort(404, 'Berkas fisik tidak ditemukan di server.');
        }

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($attachment->path, $attachment->original_name);
        }

        return Storage::disk('local')->response($attachment->path, $attachment->original_name);
    }

    private function visitorAccessRedirect(?User $user): ?RedirectResponse
    {
        return EnsureVisitorApproved::checkAccess(request(), $user);
    }

    private function applyChangeDefaults(Request $request, Booking $parentBooking, User $user): void
    {
        if (! $request->filled('pic_name') && $request->filled('requester_name')) {
            $request->merge(['pic_name' => $request->input('requester_name')]);
        }
        if (! $request->filled('pic_name')) {
            $defaultPicName = $parentBooking->pic_name;
            if (! $defaultPicName) {
                $defaultPicName = $parentBooking->requester_name;
            }
            if (! $defaultPicName) {
                $defaultPicName = $user->name;
            }
            if (! $defaultPicName) {
                $defaultPicName = 'Peminjam';
            }
            $request->merge(['pic_name' => $defaultPicName]);
        }
        if (! $request->filled('pic_phone')) {
            $defaultPhone = $parentBooking->pic_phone;
            if (! $defaultPhone) {
                $defaultPhone = $user->phone;
            }
            if (! $defaultPhone) {
                $defaultPhone = '08123456789';
            }
            $request->merge(['pic_phone' => $defaultPhone]);
        }
        if (! $request->filled('purpose')) {
            $request->merge(['purpose' => $parentBooking->purpose]);
        }
    }

    private function validateBookingPayload(Request $request, bool $isChange): array
    {
        $rules = [
            'pic_name' => ['required', 'string', 'max:70'],
            'pic_phone' => ['required', 'string', 'max:15'],
            'purpose' => ['required', 'string', 'max:255'],
            'slots' => ['required', 'array', 'min:1'],
            'slots.*.room_id' => ['required', 'exists:room,id'],
            'slots.*.date' => ['required', 'date'],
            'slots.*.start' => ['required', 'date_format:H:i'],
            'slots.*.end' => ['required', 'date_format:H:i', 'after:slots.*.start'],
            'attachments' => ['nullable', 'array', 'max:1'],
            'attachments.*' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:2048'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:2048'],
        ];

        if ($isChange) {
            $rules['notes'] = ['required', 'string', 'max:500'];
        }

        return $request->validate($rules, [
            'pic_name.required' => 'Nama peminjam / penanggung jawab wajib diisi.',
            'pic_name.max' => 'Nama peminjam / PIC tidak boleh lebih dari :max karakter.',
            'pic_phone.required' => 'Nomor telepon / kontak PIC wajib diisi.',
            'pic_phone.max' => 'Nomor telepon PIC tidak boleh lebih dari :max karakter.',
            'purpose.required' => 'Tujuan kegiatan wajib diisi.',
            'purpose.max' => 'Informasi terlalu panjang. Jika memerlukan deskripsi yang lebih panjang, mohon lampirkan melalui berkas pendukung (file).',
            'notes.required' => 'Alasan mengubah jadwal atau ruangan wajib diisi.',
            'notes.max' => 'Alasan perubahan maksimal :max karakter.',
            'slots.required' => 'Minimal pilih 1 ruangan dan waktu pengganti.',
            'slots.min' => 'Minimal pilih 1 ruangan dan waktu pengganti.',
            'attachments.max' => 'Maksimal hanya dapat mengunggah 1 berkas lampiran.',
            'attachments.*.mimes' => 'Format berkas harus PDF, JPG, JPEG, PNG, DOC, atau DOCX.',
            'attachments.*.max' => 'Ukuran berkas lampiran maksimal 2 MB.',
            'attachment.mimes' => 'Format berkas harus PDF, JPG, JPEG, PNG, DOC, atau DOCX.',
            'attachment.max' => 'Ukuran berkas lampiran maksimal 2 MB.',
        ]);
    }

    private function validateRequestedSlots(array $slots, bool $isInternal, ?int $excludeBookingId): void
    {
        $todayStart = now()->startOfDay();
        $minVisitorDate = now()->startOfDay()->addDays(2);
        $labOpen = '07:00';
        $labClose = '22:00';

        foreach ($slots as $slot) {
            $dateCarbon = Carbon::parse($slot['date']);

            if ($dateCarbon->isSunday()) {
                throw ValidationException::withMessages([
                    'slots' => 'Peminjaman pada hari Minggu tidak diperkenankan.',
                ]);
            }

            $start = Carbon::parse("{$slot['date']} {$slot['start']}");
            $end = Carbon::parse("{$slot['date']} {$slot['end']}");

            if ($isInternal) {
                if ($dateCarbon->copy()->startOfDay()->lt($todayStart)) {
                    throw ValidationException::withMessages([
                        'slots' => 'Tanggal peminjaman tidak boleh di masa lalu.',
                    ]);
                }
                if ($dateCarbon->isSameDay(now()) && $end->lte(now())) {
                    throw ValidationException::withMessages([
                        'slots' => 'Waktu selesai peminjaman pada hari ini sudah terlewat.',
                    ]);
                }
            } elseif ($dateCarbon->copy()->startOfDay()->lt($minVisitorDate)) {
                throw ValidationException::withMessages([
                    'slots' => 'Waktu peminjaman minimal diajukan H-2 (paling cepat ' . $minVisitorDate->translatedFormat('l, d F Y') . ').',
                ]);
            }

            if ($slot['start'] < $labOpen || $slot['end'] > $labClose) {
                throw ValidationException::withMessages([
                    'slots' => "Peminjaman harus berada di dalam jam operasional laboratorium ({$labOpen} - {$labClose}).",
                ]);
            }

            if (! BookingDetail::isSlotAvailable($slot['room_id'], $start, $end, $excludeBookingId)) {
                throw ValidationException::withMessages([
                    'slots' => "Ruangan {$slot['room_id']} pada tanggal {$slot['date']} ({$slot['start']} - {$slot['end']}) sudah terisi oleh jadwal kuliah atau peminjaman lain.",
                ]);
            }
        }

        $slotCount = count($slots);
        for ($i = 0; $i < $slotCount; $i++) {
            for ($j = $i + 1; $j < $slotCount; $j++) {
                $slotA = $slots[$i];
                $slotB = $slots[$j];

                if (
                    (string) $slotA['room_id'] === (string) $slotB['room_id']
                    && $slotA['date'] === $slotB['date']
                    && $slotA['start'] < $slotB['end']
                    && $slotA['end'] > $slotB['start']
                ) {
                    throw ValidationException::withMessages([
                        'slots' => "Ruangan {$slotA['room_id']} pada tanggal {$slotA['date']} dipilih lebih dari satu kali pada jam yang beririsan.",
                    ]);
                }
            }
        }
    }

    private function extractAttachment(Request $request): ?UploadedFile
    {
        if ($request->hasFile('attachment') && $request->file('attachment')->isValid()) {
            return $request->file('attachment');
        }

        if ($request->hasFile('attachments')) {
            $rawFiles = $request->file('attachments');
            if (is_array($rawFiles)) {
                $files = $rawFiles;
            } else {
                $files = [$rawFiles];
            }
            foreach ($files as $file) {
                if ($file && $file->isValid()) {
                    return $file;
                }
            }
        }

        return null;
    }

    private function determineInitialStatuses(bool $isChange, bool $isInternal, bool $bypassApproval, array $slots): array
    {
        if ($bypassApproval) {
            return [BookingStatus::APPROVED, BookingDetailStatus::APPROVED];
        }

        if ($isChange) {
            return [BookingStatus::PENDING_KALAB, BookingDetailStatus::PENDING];
        }

        $hasSaturdaySlot = false;
        foreach ($slots as $slot) {
            if (Carbon::parse($slot['date'])->isSaturday()) {
                $hasSaturdaySlot = true;
                break;
            }
        }

        if ($isInternal && ! $hasSaturdaySlot) {
            return [BookingStatus::APPROVED, BookingDetailStatus::APPROVED];
        }

        return [BookingStatus::PENDING_KAPRODI, BookingDetailStatus::PENDING];
    }

    private function recordSubmissionLog(
        Request $request,
        User $user,
        Booking $booking,
        array $data,
        bool $isChange,
        bool $hasAttachment
    ): void {
        $roomsSummary = collect($data['slots'])->pluck('room_id')->unique()->join(', ');

        if ($isChange) {
            ActivityLog::record(
                $user->id,
                'reschedule',
                'booking',
                $booking->id,
                "Mengubah jadwal/ruangan untuk peminjaman #{$booking->id} ({$roomsSummary}). Alasan: {$data['notes']}",
                $request->ip()
            );
            return;
        }

        $autoNote = '';
        if ($booking->status === BookingStatus::APPROVED) {
            $autoNote = ' (Disetujui otomatis internal hari kerja)';
        }
        $attNote = '.';
        if ($hasAttachment) {
            $attNote = ' dengan 1 berkas lampiran.';
        }

        ActivityLog::record(
            $user->id,
            'create',
            'booking',
            $booking->id,
            "Mengajukan peminjaman ruangan #{$booking->id} ({$roomsSummary}) untuk kegiatan: {$booking->purpose}{$autoNote}{$attNote}",
            $request->ip()
        );
    }

    private function buildSubmissionSuccessMessage(Booking $booking, bool $isChange): string
    {
        if ($booking->status === BookingStatus::APPROVED) {
            return 'Pengajuan peminjaman berhasil dikirim dan langsung disetujui.';
        }

        if ($isChange) {
            return 'Pengajuan perubahan jadwal berhasil dikirim dan menunggu persetujuan Kepala Lab.';
        }

        return 'Pengajuan peminjaman berhasil dikirim.';
    }
}
