<?php

namespace App\Http\Controllers;

use App\Constants\BookingType;
use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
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
        $rooms = Room::where('is_active', true)->orderBy('id')->get();

        $search = $request->input('search');
        $status = $request->input('status');
        $periodId = $request->input('period_id');
        $roomId = $request->input('room_id');
        $type = $request->input('type');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        if ($request->user()->isInternal()) {
            $query = Booking::with(['details.room', 'user'])->withCount('attachments');
        } else {
            $query = $request->user()->bookings()->with(['details.room'])->withCount('attachments');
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
            $query->whereHas('details', fn ($dq) => $dq->where('room_id', $roomId));
        }

        if ($type !== null && $type !== '') {
            $query->where('type', (int) $type);
        }

        if ($dateFrom) {
            $query->whereHas('details', fn ($dq) => $dq->where('booking_date', '>=', $dateFrom));
        }

        if ($dateTo) {
            $query->whereHas('details', fn ($dq) => $dq->where('booking_date', '<=', $dateTo));
        }

        if ($status !== null && $status !== '') {
            if ($status === 'done') {
                $query->whereIn('status', [BookingStatus::APPROVED->value, BookingStatus::REJECTED->value]);
            } else {
                $query->where('status', (int) $status);
            }
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('pic_name', 'like', "%{$search}%")
                  ->orWhere('purpose', 'like', "%{$search}%")
                  ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                  ->orWhereHas('details.room', fn ($rq) => $rq->where('name', 'like', "%{$search}%")->orWhere('id', 'like', "%{$search}%"));
            });
        }

        $bookings = $query->latest('id')->get();

        return view('bookings.index', compact(
            'bookings',
            'allPeriods',
            'rooms',
            'periodId',
            'roomId',
            'type',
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

        $statusVal = $booking->status instanceof BookingStatus ? $booking->status->value : (int) $booking->status;
        $canApproveKaprodi = $user->hasRole('Kepala_Prodi') && $statusVal === BookingStatus::PENDING_KAPRODI->value;
        $canApproveKalab = $user->hasRole('Kepala_Lab') && $statusVal === BookingStatus::PENDING_KALAB->value;

        $excludeId = (int) ($booking->type ?? 0) === BookingType::RESCHEDULE ? $booking->parent_booking_id : null;
        $detailMeta = [];

        foreach ($booking->details as $dt) {
            $dStatusVal = $dt->status instanceof BookingDetailStatus ? $dt->status->value : (int) $dt->status;
            $isPending = $dStatusVal === BookingDetailStatus::PENDING->value;

            $lock = $isPending ? $dt->blockingQueueLock() : null;
            $isAvail = $isPending
                ? BookingDetail::isSlotAvailable($dt->room_id, $dt->start_datetime, $dt->end_datetime, $excludeId)
                : true;
            $queuePos = $isPending ? $dt->pendingQueuePosition() : null;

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

        $firstDetail = $booking->details()->orderBy('booking_date')->orderBy('start_time')->first();
        $meetsDeadline = false;

        if ($firstDetail) {
            $firstStart = Carbon::parse($firstDetail->booking_date->toDateString() . ' ' . $firstDetail->start_time);
            if ($user->isInternal()) {
                $meetsDeadline = $firstStart->gt(now());
            } else {
                $meetsDeadline = $firstDetail->booking_date->copy()->startOfDay()->gte(now()->startOfDay()->addDays(2));
            }
        }

        $canChange = $booking->user_id === $user->id
            && $booking->status === BookingStatus::APPROVED
            && $meetsDeadline;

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

        $isChange = $request->input('type') === 'change' || $request->filled('parent_booking_id');
        $parentBooking = null;

        if ($isChange) {
            $parentBooking = Booking::findOrFail($request->input('parent_booking_id'));
            abort_unless($parentBooking->user_id === $user->id || $user->isInternal(), 403);
            $this->applyChangeDefaults($request, $parentBooking, $user);
        }

        $data = $this->validateBookingPayload($request, $isChange);
        $isInternal = $user->isInternal();
        $bypassApproval = $user->hasRole('Staf_Lab', 'Kepala_Lab', 'Admin');
        $excludeBookingId = $parentBooking?->id;

        $this->validateRequestedSlots($data['slots'], $isInternal, $excludeBookingId);

        $validFile = $this->extractAttachment($request);
        [$bookingStatus, $detailStatus] = $this->determineInitialStatuses($isChange, $isInternal, $bypassApproval, $data['slots']);

        // Kunci baris slot terkait di dalam transaksi untuk mencegah bentrok/race condition saat submit bersamaan
        $booking = DB::transaction(function () use ($request, $user, $data, $isChange, $parentBooking, $validFile, $bookingStatus, $detailStatus, $excludeBookingId) {
            foreach ($data['slots'] as $slot) {
                $start = Carbon::parse("{$slot['date']} {$slot['start']}");
                $end = Carbon::parse("{$slot['date']} {$slot['end']}");

                BookingDetail::where('room_id', (string) $slot['room_id'])
                    ->whereDate('booking_date', $slot['date'])
                    ->lockForUpdate()
                    ->get();

                if (! BookingDetail::isSlotAvailable($slot['room_id'], $start, $end, $excludeBookingId)) {
                    throw ValidationException::withMessages([
                        'slots' => "Ruangan {$slot['room_id']} pada tanggal {$slot['date']} ({$slot['start']} - {$slot['end']}) sudah terisi oleh jadwal kuliah atau peminjaman lain.",
                    ]);
                }
            }

            $booking = Booking::create([
                'user_id' => $user->id,
                'parent_booking_id' => $parentBooking?->id,
                'type' => $isChange ? BookingType::RESCHEDULE : BookingType::NEW_BOOKING,
                'pic_name' => $data['pic_name'],
                'pic_phone' => $data['pic_phone'] ?? null,
                'purpose' => $data['purpose'],
                'status' => $bookingStatus,
                'decision_note' => $isChange ? ($data['notes'] ?? null) : null,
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

            if ($isChange && $parentBooking && $bookingStatus === BookingStatus::APPROVED) {
                $parentBooking->update(['status' => BookingStatus::CANCELLED]);
                $parentBooking->details()->update(['status' => BookingDetailStatus::CANCELLED]);
            }

            $this->recordSubmissionLog($request, $user, $booking, $data, $isChange, $parentBooking, $validFile !== null);

            return $booking;
        });

        if ($booking->status === BookingStatus::APPROVED) {
            $booking->notifyFinalResult();
        } elseif ($isChange) {
            $booking->notifyRescheduleSubmission();
        } else {
            $booking->notifyNewSubmission();
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('success', $this->buildSubmissionSuccessMessage($booking, $isChange));
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $user = $request->user();
        if ((string) $booking->user_id !== (string) $user->id) {
            abort(403, 'Hanya peminjam yang bersangkutan yang dapat membatalkan peminjaman ini.');
        }

        $firstDetail = $booking->details()->orderBy('booking_date')->orderBy('start_time')->first();
        if ($firstDetail) {
            $firstStart = Carbon::parse($firstDetail->booking_date->toDateString() . ' ' . $firstDetail->start_time);
            if ($firstStart->lt(now())) {
                abort(403, 'Peminjaman tidak dapat dibatalkan karena waktu kegiatan telah dimulai.');
            }
            if (
                ! $user->isInternal()
                && $booking->status === BookingStatus::APPROVED
                && $firstDetail->booking_date->copy()->startOfDay()->lt(now()->startOfDay()->addDays(2))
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
        if (! $user || $user->isInternal()) {
            return null;
        }

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('warning', 'Harap verifikasi email Anda terlebih dahulu.');
        }

        if ($user->status === 'rejected') {
            return redirect()->route('bookings.index')
                ->with('error', 'Akun pendaftaran Anda tidak disetujui / ditolak oleh pengelola laboratorium.');
        }

        if ($user->status !== 'active' || ! $user->is_active) {
            return redirect()->route('bookings.index')
                ->with('warning', 'Akun Anda saat ini masih berstatus "Menunggu Persetujuan" dari Kepala Lab / Staf Lab. Anda belum dapat mengajukan peminjaman laboratorium sampai akun Anda disetujui.');
        }

        return null;
    }

    private function applyChangeDefaults(Request $request, Booking $parentBooking, User $user): void
    {
        if (! $request->filled('pic_name') && $request->filled('requester_name')) {
            $request->merge(['pic_name' => $request->input('requester_name')]);
        }
        if (! $request->filled('pic_name')) {
            $defaultPicName = $parentBooking->pic_name ?: ($parentBooking->requester_name ?: $user->name);
            $request->merge(['pic_name' => $defaultPicName ?: 'Peminjam']);
        }
        if (! $request->filled('pic_phone')) {
            $request->merge(['pic_phone' => $parentBooking->pic_phone ?: ($user->phone ?: '08123456789')]);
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

        // Cek apakah user memasukkan slot kembar/beririsan untuk ruangan & tanggal yang sama dalam satu form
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
            $files = is_array($rawFiles) ? $rawFiles : [$rawFiles];
            foreach ($files as $file) {
                if ($file && $file->isValid()) {
                    return $file;
                }
            }
        }

        return null;
    }

    /**
     * @return array{0: BookingStatus, 1: BookingDetailStatus}
     */
    private function determineInitialStatuses(bool $isChange, bool $isInternal, bool $bypassApproval, array $slots): array
    {
        if ($bypassApproval) {
            return [BookingStatus::APPROVED, BookingDetailStatus::APPROVED];
        }

        $hasSaturdaySlot = false;
        foreach ($slots as $slot) {
            if (Carbon::parse($slot['date'])->isSaturday()) {
                $hasSaturdaySlot = true;
                break;
            }
        }

        if ($isChange) {
            if ($isInternal && $hasSaturdaySlot) {
                return [BookingStatus::PENDING_KAPRODI, BookingDetailStatus::PENDING];
            }

            return [BookingStatus::PENDING_KALAB, BookingDetailStatus::PENDING];
        }

        // Peminjaman internal (Dosen/Kaprodi) hari Senin-Jumat langsung disetujui; hari Sabtu & visitor tetap melewati Kaprodi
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
        ?Booking $parentBooking,
        bool $hasAttachment
    ): void {
        $roomsSummary = collect($data['slots'])->pluck('room_id')->unique()->join(', ');

        if ($isChange) {
            ActivityLog::record(
                $user->id,
                'reschedule',
                'booking',
                $booking->id,
                "Mengajukan perubahan jadwal/ruangan untuk peminjaman sebelumnya #{$parentBooking->id} ({$roomsSummary}). Alasan: {$data['notes']}",
                $request->ip()
            );
            return;
        }

        $autoNote = $booking->status === BookingStatus::APPROVED
            ? ' (Disetujui otomatis internal hari kerja)'
            : '';
        $attNote = $hasAttachment ? ' dengan 1 berkas lampiran.' : '.';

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

        if ($isChange && $booking->status === BookingStatus::PENDING_KAPRODI) {
            return 'Pengajuan perubahan jadwal untuk hari Sabtu berhasil dikirim dan menunggu persetujuan Kaprodi.';
        }

        if ($isChange) {
            return 'Pengajuan perubahan jadwal berhasil dikirim dan langsung menunggu persetujuan Kepala Lab.';
        }

        return 'Pengajuan peminjaman berhasil dikirim.';
    }
}
