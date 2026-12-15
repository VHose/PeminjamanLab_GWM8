@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h1 class="h3 fw-bold mb-1">Detail Peminjaman Ruangan</h1>
                <p class="text-secondary mb-0">Diajukan pada {{ \App\Support\DateFormatter::fullDate($booking->created_at) }}, {{ $booking->created_at->format('H:i') }} WIB</p>
            </div>
            <div class="d-flex gap-2">
                @if($canApproveKaprodi || $canApproveKalab)
                    <a class="btn btn-outline-primary" href="{{ route('approvals.index') }}">Kembali ke Persetujuan</a>
                @endif
                <a class="btn btn-outline-secondary" href="{{ route('bookings.index') }}">Kembali ke Daftar</a>
            </div>
        </div>

        @if($booking->parent)
            <div class="alert alert-info border shadow-sm mb-4 small">
                <div class="fw-bold mb-1">
                    Pengajuan Perubahan Jadwal untuk <a href="{{ route('bookings.show', $booking->parent) }}" class="alert-link">Peminjaman #{{ $booking->parent->id }}</a>
                </div>
                @if($booking->statusValue() === \App\Enums\BookingStatus::PENDING_KALAB->value)
                    <div>Jadwal lama tetap terkunci dan aktif sampai Kepala Lab menyetujui perubahan ini. Jika pengajuan ini ditolak atau dibatalkan, jadwal lama tetap berlaku.</div>
                @elseif($booking->statusValue() === \App\Enums\BookingStatus::APPROVED->value)
                    <div>Perubahan jadwal telah disetujui. Slot lama pada Peminjaman #{{ $booking->parent->id }} telah dilepas otomatis.</div>
                @elseif($booking->statusValue() === \App\Enums\BookingStatus::REJECTED->value)
                    <div>Permohonan perubahan ini ditolak. Jadwal lama pada <a href="{{ route('bookings.show', $booking->parent) }}" class="alert-link">Peminjaman #{{ $booking->parent->id }}</a> tetap berlaku dan tidak berubah.</div>
                @endif
                @if($booking->parent->details->isNotEmpty())
                    <div class="mt-2 pt-2 border-top border-info border-opacity-25">
                        <span class="fw-semibold">Jadwal asal:</span>
                        @foreach($booking->parent->details as $pdt)
                            <span class="text-dark">{{ $pdt->room ? $pdt->room->labelWithCapacity() : $pdt->room_id }} ({{ \App\Support\DateFormatter::shortDate($pdt->start_datetime) }}, {{ $pdt->start_datetime->format('H:i') }}-{{ $pdt->end_datetime->format('H:i') }})</span>@if(!$loop->last); @endif
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        @if(!empty($activeReschedule))
            <div class="alert alert-warning border shadow-sm mb-4 small d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <strong>Perubahan Jadwal Sedang Diproses:</strong> Peminjaman ini memiliki permohonan ubah jadwal (#{{ $activeReschedule->id }}) yang sedang menunggu persetujuan Kepala Lab. Slot saat ini tetap aman sampai keputusan final.
                </div>
                <a href="{{ route('bookings.show', $activeReschedule) }}" class="btn btn-sm btn-warning text-dark fw-semibold">Lihat Permohonan #{{ $activeReschedule->id }}</a>
            </div>
        @endif

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h5 fw-bold mb-0">Informasi Peminjaman</h2>
                <div>
                    @php
                        $statusVal = $booking->statusValue();
                        $hasRejectedDetail = $booking->details->contains(function ($dtItem) {
                            return $dtItem->statusValue() === \App\Enums\BookingDetailStatus::REJECTED->value;
                        });
                    @endphp
                    @if($statusVal === 2)
                        @if($hasRejectedDetail)
                            <span class="badge text-bg-warning text-dark fs-6">Diterima Sebagian</span>
                        @else
                            <span class="badge text-bg-success fs-6">Diterima</span>
                        @endif
                    @elseif($statusVal === 3)
                        <span class="badge text-bg-danger fs-6">Ditolak</span>
                    @elseif($statusVal === 0)
                        <span class="badge text-bg-warning fs-6">Menunggu Kaprodi</span>
                    @elseif($statusVal === 1)
                        <span class="badge text-bg-primary fs-6">Menunggu Kalab</span>
                    @else
                        <span class="badge text-bg-secondary fs-6">{{ $booking->status_label }}</span>
                    @endif
                </div>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="text-secondary small">Nama Peminjam / Penanggung Jawab</div>
                        <div class="fw-bold fs-6">{{ $booking->requester_name }}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-secondary small">Kontak PIC (Telepon / WA)</div>
                        <div class="fw-bold fs-6">
                            @if($booking->pic_phone)
                                {{ $booking->pic_phone }}
                            @else
                                -
                            @endif
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="text-secondary small">Tujuan Kegiatan</div>
                        <div class="fw-normal">{{ $booking->purpose }}</div>
                    </div>
                    @if($booking->decision_note)
                        <div class="col-12">
                            <div class="text-secondary small">Catatan / Alasan Keputusan</div>
                            <div class="alert alert-light border mb-0 text-danger fw-semibold">{{ $booking->decision_note }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @php
            $displayAttachments = $effectiveAttachments ?? $booking->attachments;
        @endphp
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h5 fw-bold mb-0">
                    Berkas Pendukung Kegiatan
                </h2>
                <span class="small text-secondary">{{ $displayAttachments->count() }} Berkas</span>
            </div>
            <div class="card-body">
                @if($displayAttachments->isEmpty())
                    <p class="text-secondary mb-0 fst-italic">
                        Tidak ada berkas lampiran (surat izin, poster, atau proposal) yang diunggah untuk peminjaman ini.
                    </p>
                @else
                    <div class="list-group list-group-flush border rounded">
                        @foreach($displayAttachments as $att)
                            <div class="list-group-item d-flex justify-content-between align-items-center py-3 flex-wrap gap-2">
                                <div>
                                    <div class="fw-semibold text-dark">{{ $att->original_name }}</div>
                                    @php
                                        $uploadedTimeText = \App\Support\DateFormatter::shortDateTime($att->created_at);
                                    @endphp
                                    <div class="small text-secondary">
                                        {{ $att->formatted_size }} &bull; Diunggah {{ $uploadedTimeText }}
                                    </div>
                                </div>
                                <div class="d-flex gap-2">
                                    <a href="{{ route('bookings.attachments.show', [$booking, $att]) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                        Buka / Pratinjau
                                    </a>
                                    <a href="{{ route('bookings.attachments.show', [$booking, $att, 'download' => 1]) }}" class="btn btn-sm btn-primary">
                                        Unduh
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3">
                <h2 class="h5 fw-bold mb-0">Daftar Ruangan & Status Persetujuan per Ruangan</h2>
            </div>

            @if($canApproveKaprodi || $canApproveKalab)
                @php
                    if ($canApproveKaprodi) {
                        $approvalActionUrl = route('approvals.decideKaprodi', $booking);
                    } else {
                        $approvalActionUrl = route('approvals.decideKalab', $booking);
                    }
                @endphp
                <form method="post" action="{{ $approvalActionUrl }}" id="approvalChecklistForm">
                    @csrf
                    <input type="hidden" name="checklist_mode" value="1">
                    <input type="hidden" name="status" id="approvalChecklistStatusInput" value="approved">
            @endif

            <div class="card-body p-0 table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            @if($canApproveKaprodi || $canApproveKalab)
                                <th class="text-center" style="width: 48px;">
                                    <input type="checkbox" class="form-check-input" id="checkAllRooms" checked title="Pilih semua ruangan yang tersedia">
                                </th>
                            @endif
                            <th>Ruangan</th>
                            <th>Tanggal</th>
                            <th>Waktu Mulai</th>
                            <th>Waktu Selesai</th>
                            <th>Status Ruangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($booking->details as $dt)
                            @php
                                $dKey = $dt->getRouteKey();
                                $meta = $detailMeta[$dKey] ?? ['lock' => null, 'is_available' => true, 'queue_position' => 1, 'can_approve' => true];
                                $dStatusVal = $dt->statusValue();
                                $isPendingDetail = $dStatusVal === \App\Enums\BookingDetailStatus::PENDING->value;
                                $isLocked = $meta['lock'] !== null;
                                $isAvail = (bool) $meta['is_available'];
                                $canCheckThis = $isPendingDetail && ! $isLocked && $isAvail;

                                if ($dt->room) {
                                    $detailRoomLabel = $dt->room->labelWithCapacity();
                                } else {
                                    $detailRoomLabel = $dt->room_id ?? '-';
                                }
                            @endphp
                            <tr>
                                @if($canApproveKaprodi || $canApproveKalab)
                                    <td class="text-center">
                                        @if($isPendingDetail)
                                            <input class="form-check-input room-approve-checkbox" type="checkbox" name="approved_details[]" value="{{ $dKey }}" @if($canCheckThis) checked @else disabled @endif>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif
                                <td class="fw-bold">
                                    {{ $detailRoomLabel }}
                                    @if($isPendingDetail && ($meta['queue_position'] ?? 1) > 1)
                                        <span class="small fw-semibold text-warning-emphasis ms-1">(Antrean #{{ $meta['queue_position'] }})</span>
                                    @endif
                                </td>
                                <td>{{ \App\Support\DateFormatter::fullDate($dt->start_datetime, true) }}</td>
                                <td>{{ $dt->start_datetime->format('H:i') }}</td>
                                <td>{{ $dt->end_datetime->format('H:i') }}</td>
                                <td>
                                    @if($dStatusVal === 1)
                                        <span class="badge bg-success">Disetujui</span>
                                        <div class="mt-1">
                                            <a href="{{ \App\Support\BookingCalendarGenerator::googleCalendarUrl($booking, $dt) }}"
                                               target="_blank"
                                               rel="noopener noreferrer"
                                               class="btn btn-sm btn-outline-secondary py-0 px-2"
                                               style="font-size: 0.72rem;">
                                                + Google Calendar
                                            </a>
                                        </div>
                                    @elseif($dStatusVal === 2)
                                        <span class="badge bg-danger">Ditolak</span>
                                    @elseif($dStatusVal === 3)
                                        <span class="badge bg-secondary">Dibatalkan</span>
                                    @else
                                        <span class="badge bg-warning text-dark">Menunggu</span>
                                    @endif

                                    @if($isPendingDetail && $isLocked)
                                        <div class="small text-danger mt-1">
                                            Terkunci oleh antrean sebelumnya ({{ $meta['lock']['blocking_requester'] }}) hingga {{ \App\Support\DateFormatter::shortDateTime($meta['lock']['locked_until']) }} WIB.
                                        </div>
                                    @elseif($isPendingDetail && ! $isAvail)
                                        <div class="small text-danger mt-1">
                                            Bentrok dengan jadwal kuliah atau peminjaman lain yang sudah disetujui.
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($canApproveKaprodi || $canApproveKalab)
                    <div class="card-footer bg-light p-3">
                        <div class="mb-3">
                            <label for="approvalNotesInput" class="form-label fw-semibold small mb-1">Catatan / Alasan Penolakan (Wajib diisi bila ada ruangan yang tidak dicentang / ditolak)</label>
                            <textarea name="notes" id="approvalNotesInput" rows="2" maxlength="150" class="form-control form-control-sm @error('notes') is-invalid @enderror" placeholder="Tuliskan catatan keputusan atau alasan penolakan...">{{ old('notes') }}</textarea>
                            @error('notes')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="d-flex justify-content-end gap-2 flex-wrap">
                            <button type="button" class="btn btn-outline-danger" id="btnRejectAllChecklist">Tolak Semua</button>
                            <button type="submit" class="btn btn-success fw-semibold" id="btnSubmitChecklist">
                                @if($canApproveKaprodi)
                                    Simpan Keputusan Kaprodi (Teruskan ke Kalab)
                                @else
                                    Simpan Keputusan Kepala Lab
                                @endif
                            </button>
                        </div>
                    </div>
                </form>
            @endif
        </div>

        @php
            $currentUser = auth()->user();
            $canCancel = $booking->canBeCancelledBy($currentUser);
            $canChange = $booking->canBeChangedBy($currentUser);
        @endphp

        @if($canCancel || $canChange)
            <div class="card shadow-sm border-0 mb-5">
                <div class="card-body d-flex justify-content-end gap-2">
                    @if($canChange)
                        <a class="btn btn-warning" href="{{ route('bookings.change', $booking) }}">Ajukan Ubah Jadwal / Ruangan</a>
                    @endif
                    @if($canCancel)
                        <form method="post" action="{{ route('bookings.cancel', $booking) }}" data-confirm="Apakah Anda yakin ingin membatalkan peminjaman ini? Tindakan ini tidak dapat diulang.">
                            @csrf
                            <button type="submit" class="btn btn-danger">Batalkan Peminjaman</button>
                        </form>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@if($canApproveKaprodi || $canApproveKalab)
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('approvalChecklistForm');
    if (!form) return;

    const checkAll = document.getElementById('checkAllRooms');
    const boxes = Array.from(form.querySelectorAll('.room-approve-checkbox:not(:disabled)'));
    const notesInput = document.getElementById('approvalNotesInput');
    const statusInput = document.getElementById('approvalChecklistStatusInput');
    const btnRejectAll = document.getElementById('btnRejectAllChecklist');

    function syncCheckAllState() {
        if (!checkAll) return;
        if (boxes.length === 0) {
            checkAll.checked = false;
            checkAll.disabled = true;
            return;
        }
        checkAll.checked = boxes.every(function (cb) { return cb.checked; });
    }

    if (checkAll) {
        checkAll.addEventListener('change', function () {
            const isChecked = this.checked;
            boxes.forEach(function (cb) { cb.checked = isChecked; });
        });
    }

    boxes.forEach(function (cb) {
        cb.addEventListener('change', syncCheckAllState);
    });
    syncCheckAllState();

    if (btnRejectAll) {
        btnRejectAll.addEventListener('click', function () {
            boxes.forEach(function (cb) { cb.checked = false; });
            syncCheckAllState();
            statusInput.value = 'rejected';
            if (!notesInput.value.trim()) {
                notesInput.focus();
                if (typeof window.showAppToast === 'function') {
                    window.showAppToast('Silakan isi alasan penolakan terlebih dahulu sebelum menolak semua ruangan.', 'warning');
                }
                return;
            }
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });
    }

    form.addEventListener('submit', function (e) {
        const allBoxes = Array.from(form.querySelectorAll('.room-approve-checkbox'));
        const checkedCount = allBoxes.filter(function (cb) { return cb.checked && !cb.disabled; }).length;
        const rejectedCount = allBoxes.length - checkedCount;

        if (checkedCount === 0) {
            statusInput.value = 'rejected';
        } else {
            statusInput.value = 'approved';
        }

        if (rejectedCount > 0 && !notesInput.value.trim()) {
            e.preventDefault();
            notesInput.focus();
            if (typeof window.showAppToast === 'function') {
                window.showAppToast('Alasan penolakan wajib diisi karena ada ruangan yang ditolak / tidak dicentang.', 'danger');
            }
        }
    });
});
</script>
@endpush
@endif
