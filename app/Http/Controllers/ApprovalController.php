<?php

namespace App\Http\Controllers;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\Period;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isKaprodi = $user->hasRole('Kepala_Prodi');
        $isKalab = $user->hasRole('Kepala_Lab');
        $search = $request->input('search');

        $query = Booking::with(['details.room', 'user', 'attachments', 'parent.details.room', 'parent.attachments']);

        if ($isKaprodi && $isKalab) {
            $query->whereIn('status', [BookingStatus::PENDING_KAPRODI, BookingStatus::PENDING_KALAB]);
        } elseif ($isKaprodi) {
            $query->where('status', BookingStatus::PENDING_KAPRODI);
        } elseif ($isKalab) {
            $query->where('status', BookingStatus::PENDING_KALAB);
        } else {
            $query->whereRaw('0 = 1');
        }

        if ($search) {
            $query->search($search);
        }

        $allPeriods = Period::orderByDesc('start_date')->get();
        $rooms = Room::where('is_active', true)->orderBy('id')->get();
        $pendingBookings = $query->latest('created_at')->get();

        $bookingQueueMeta = [];
        foreach ($pendingBookings as $pb) {
            $hasLock = false;
            $lockedUntil = null;
            $maxQueue = 1;

            foreach ($pb->details as $dt) {
                if ($dt->statusValue() !== BookingDetailStatus::PENDING->value) {
                    continue;
                }

                $pos = $dt->pendingQueuePosition();
                if ($pos > $maxQueue) {
                    $maxQueue = $pos;
                }

                $lock = $dt->blockingQueueLock();
                if ($lock !== null) {
                    $hasLock = true;
                    if ($lockedUntil === null || $lock['locked_until']->gt($lockedUntil)) {
                        $lockedUntil = $lock['locked_until'];
                    }
                }
            }

            $bookingQueueMeta[$pb->id] = [
                'has_lock' => $hasLock,
                'locked_until' => $lockedUntil,
                'max_queue' => $maxQueue,
            ];
        }

        return view('approvals.index', compact(
            'pendingBookings',
            'isKaprodi',
            'isKalab',
            'allPeriods',
            'rooms',
            'bookingQueueMeta'
        ));
    }

    public function decideKaprodi(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->hasRole('Kepala_Prodi'), 403);
        abort_unless($booking->status === BookingStatus::PENDING_KAPRODI, 400, 'Pengajuan ini tidak sedang menunggu persetujuan Kaprodi.');

        [$toApprove, $toReject, $notes] = $this->partitionChecklistDetails($request, $booking);

        $outcome = DB::transaction(function () use ($request, $booking, $toApprove, $toReject, $notes) {
            $lockedBooking = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedBooking->status === BookingStatus::PENDING_KAPRODI, 400, 'Pengajuan ini tidak sedang menunggu persetujuan Kaprodi.');

            foreach ($toApprove as $dt) {
                $this->ensureNoBlockingQueueLock($dt);
            }

            foreach ($toReject as $dt) {
                $dt->update(['status' => BookingDetailStatus::REJECTED]);
            }

            if ($toApprove->isNotEmpty()) {
                $decisionNote = $notes ?: $lockedBooking->decision_note;
                $lockedBooking->update([
                    'status' => BookingStatus::PENDING_KALAB,
                    'decision_note' => $decisionNote,
                ]);

                $approvedRooms = $toApprove->pluck('room_id')->join(', ');
                $rejectedRooms = $toReject->pluck('room_id')->join(', ');
                $rejectedSuffix = $rejectedRooms !== '' ? " (ditolak: [{$rejectedRooms}])" : '';
                $desc = "Disetujui oleh Kaprodi untuk ruangan [{$approvedRooms}]{$rejectedSuffix}, diteruskan ke Kepala Lab.";

                ActivityLog::record($request->user()->id, 'approve', 'booking', (string) $lockedBooking->id, $desc, $request->ip());

                return 'forward';
            }

            $lockedBooking->update([
                'status' => BookingStatus::REJECTED,
                'decision_note' => $notes,
            ]);

            ActivityLog::record(
                $request->user()->id,
                'reject',
                'booking',
                (string) $lockedBooking->id,
                'Ditolak oleh Kepala Program Studi. Alasan: ' . $notes,
                $request->ip()
            );

            return 'reject';
        });

        $booking->refresh();
        if ($outcome === 'forward') {
            $booking->notifyKaprodiApproved();
        } else {
            $booking->notifyFinalResult();
        }

        return redirect()->route('approvals.index')->with('success', 'Keputusan Kaprodi berhasil disimpan.');
    }

    public function decideKalab(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->hasRole('Kepala_Lab'), 403);
        abort_unless($booking->status === BookingStatus::PENDING_KALAB, 400, 'Pengajuan ini tidak sedang menunggu persetujuan Kepala Lab.');

        [$toApprove, $toReject, $notes] = $this->partitionChecklistDetails($request, $booking);

        DB::transaction(function () use ($request, $booking, $toApprove, $toReject, $notes) {
            $lockedBooking = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedBooking->status === BookingStatus::PENDING_KALAB, 400, 'Pengajuan ini tidak sedang menunggu persetujuan Kepala Lab.');

            $parentBooking = null;
            $excludeParentId = null;
            if ($lockedBooking->parent_booking_id !== null) {
                $parentBooking = Booking::where('id', $lockedBooking->parent_booking_id)->lockForUpdate()->first();
                if ($parentBooking) {
                    $excludeParentId = (int) $parentBooking->id;
                }
            }

            foreach ($toApprove as $dt) {
                $this->ensureSlotLockFreeAndAvailable($dt, $excludeParentId);
            }

            foreach ($toApprove as $dt) {
                $dt->update(['status' => BookingDetailStatus::APPROVED]);
            }
            foreach ($toReject as $dt) {
                $dt->update(['status' => BookingDetailStatus::REJECTED]);
            }

            $hasAnyApproved = $lockedBooking->details()->where('status', BookingDetailStatus::APPROVED)->exists();

            if ($hasAnyApproved) {
                $decisionNote = $lockedBooking->decision_note;
                if ($notes) {
                    $decisionNote = $notes;
                }
                $lockedBooking->update([
                    'status' => BookingStatus::APPROVED,
                    'decision_note' => $decisionNote,
                ]);

                $replacedParentSuffix = '';
                if ($parentBooking && $parentBooking->status === BookingStatus::APPROVED) {
                    $parentBooking->update([
                        'status' => BookingStatus::CANCELLED,
                        'decision_note' => "Digantikan oleh perubahan jadwal #{$lockedBooking->id}.",
                    ]);
                    $parentBooking->details()
                        ->where('status', BookingDetailStatus::APPROVED)
                        ->update(['status' => BookingDetailStatus::CANCELLED]);
                    $replacedParentSuffix = " (slot lama #{$parentBooking->id} dilepas otomatis)";
                }

                $approvedRooms = $toApprove->pluck('room_id')->join(', ');
                $rejectedRooms = $toReject->pluck('room_id')->join(', ');
                $rejectedSuffix = '';
                if ($rejectedRooms !== '') {
                    $rejectedSuffix = " (ditolak: [{$rejectedRooms}])";
                }
                $noteSuffix = '.';
                if ($notes) {
                    $noteSuffix = ". Catatan: {$notes}";
                }
                $desc = "Disetujui oleh Kepala Lab untuk ruangan [{$approvedRooms}]{$rejectedSuffix}{$replacedParentSuffix}{$noteSuffix}";

                ActivityLog::record($request->user()->id, 'approve', 'booking', (string) $lockedBooking->id, $desc, $request->ip());
            } else {
                $rejectNote = 'Semua ruangan ditolak oleh Kepala Lab.';
                if ($notes) {
                    $rejectNote = $notes;
                }
                $lockedBooking->update([
                    'status' => BookingStatus::REJECTED,
                    'decision_note' => $rejectNote,
                ]);

                $keptParentSuffix = '';
                if ($parentBooking && $parentBooking->status === BookingStatus::APPROVED) {
                    $keptParentSuffix = " Jadwal lama (#{$parentBooking->id}) tetap aktif.";
                }
                $reasonSuffix = '';
                if ($notes) {
                    $reasonSuffix = " Alasan: {$notes}";
                }
                ActivityLog::record(
                    $request->user()->id,
                    'reject',
                    'booking',
                    (string) $lockedBooking->id,
                    "Semua ruangan ditolak oleh Kepala Lab.{$keptParentSuffix}{$reasonSuffix}",
                    $request->ip()
                );
            }
        });

        $booking->refresh();
        if ($booking->status === BookingStatus::APPROVED || $booking->status === BookingStatus::REJECTED) {
            $booking->notifyFinalResult();
        }

        return redirect()->route('approvals.index')->with('success', 'Keputusan Kepala Lab berhasil disimpan.');
    }

    private function partitionChecklistDetails(Request $request, Booking $booking): array
    {
        $pendingDetails = $booking->details()->where('status', BookingDetailStatus::PENDING)->get();

        if ($request->input('status') === 'rejected') {
            $approvedKeys = [];
        } else {
            $approvedKeys = array_map('strval', (array) $request->input('approved_details', []));
        }

        $toApprove = $pendingDetails->filter(function (BookingDetail $d) use ($approvedKeys) {
            return in_array($d->getRouteKey(), $approvedKeys, true);
        });
        $toReject = $pendingDetails->reject(function (BookingDetail $d) use ($approvedKeys) {
            return in_array($d->getRouteKey(), $approvedKeys, true);
        });

        $notesRule = 'nullable';
        if ($toReject->isNotEmpty()) {
            $notesRule = 'required';
        }

        $validated = $request->validate([
            'notes' => [$notesRule, 'string', 'max:150'],
        ], [
            'notes.required' => 'Alasan penolakan wajib diisi apabila menolak sebagian atau seluruh ruangan.',
        ]);

        return [$toApprove, $toReject, $validated['notes'] ?? null];
    }

    private function ensureNoBlockingQueueLock(BookingDetail $detail): void
    {
        $lock = $detail->blockingQueueLock();
        if ($lock !== null) {
            throw ValidationException::withMessages([
                'status' => "Ruangan {$detail->room_id} masih terkunci oleh antrean lebih awal ({$lock['blocking_requester']}) hingga " . $lock['locked_until']->format('d/m/Y H:i') . ' WIB.',
            ]);
        }
    }

    private function ensureSlotLockFreeAndAvailable(BookingDetail $detail, ?int $excludeId): void
    {
        BookingDetail::lockRoomDate($detail->room_id, $detail->booking_date->toDateString());

        $this->ensureNoBlockingQueueLock($detail);

        if (! BookingDetail::isSlotAvailable($detail->room_id, $detail->start_datetime, $detail->end_datetime, $excludeId)) {
            throw ValidationException::withMessages([
                'status' => "Ruangan {$detail->room_id} memiliki konflik jadwal atau bentrok dengan peminjaman lain yang telah disetujui.",
            ]);
        }
    }
}
