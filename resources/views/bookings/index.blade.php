@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Daftar Peminjaman Ruangan</h1>
    </div>
    <div class="d-flex gap-2">
        @if(!auth()->user()->isInternal() && !auth()->user()->hasVerifiedEmail())
            <a href="{{ route('verification.notice') }}" class="btn btn-warning">Verifikasi Email</a>
        @elseif(!auth()->user()->isInternal() && (auth()->user()->status !== 'active' || !auth()->user()->is_active))
            <button class="btn btn-secondary" disabled title="Menunggu persetujuan akun dari Kepala Lab / Staf Lab">Menunggu Persetujuan</button>
        @else
            <a href="{{ route('bookings.create') }}" class="btn btn-primary">
                Ajukan Peminjaman
            </a>
        @endif
    </div>
</div>

@if(!auth()->user()->isInternal())
    @if(!auth()->user()->hasVerifiedEmail())
        <div class="alert alert-warning d-flex align-items-center justify-content-between mb-4 shadow-sm" role="alert">
            <div>
                <strong>Email Belum Terverifikasi:</strong> Silakan verifikasi alamat email Anda agar dapat mengajukan peminjaman laboratorium.
            </div>
            <a href="{{ route('verification.notice') }}" class="btn btn-sm btn-warning text-dark fw-semibold text-nowrap ms-3">Verifikasi Sekarang</a>
        </div>
    @elseif(auth()->user()->status === 'pending' || !auth()->user()->is_active)
        <div class="alert alert-secondary d-flex align-items-center mb-4 shadow-sm" role="alert">
            <div>
                <strong>Pendaftaran Menunggu Persetujuan:</strong> Akun Anda telah terverifikasi email dan saat ini sedang menunggu persetujuan (approval) oleh Kepala Lab / Staf Lab. Tombol pengajuan peminjaman akan otomatis aktif setelah akun Anda disetujui.
            </div>
        </div>
    @elseif(auth()->user()->status === 'rejected')
        <div class="alert alert-danger d-flex align-items-center mb-4 shadow-sm" role="alert">
            <div>
                <strong>Akun Tidak Disetujui:</strong> Pendaftaran akun visitor Anda tidak disetujui oleh pengelola laboratorium. Silakan hubungi Staf Lab atau Kepala Lab.
            </div>
        </div>
    @endif
@endif

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Periode Semester</label>
                <select id="bookingPeriodFilter" class="form-select form-select-sm">
                    <option value="">Semua Periode</option>
                    @foreach($allPeriods as $p)
                        <option value="{{ $p->id }}" data-start="{{ $p->start_date->toDateString() }}" data-end="{{ $p->end_date->toDateString() }}">
                            {{ $p->name }} {{ $p->is_active ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Ruangan Lab</label>
                <select id="bookingRoomFilter" class="form-select form-select-sm">
                    <option value="">Semua Ruangan</option>
                    @foreach($rooms as $r)
                        <option value="{{ $r->id }}">
                            {{ $r->labelWithCapacity() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Status</label>
                <select class="form-select form-select-sm" id="bookingStatusFilter">
                    <option value="">Semua Status</option>
                    <option value="0">Menunggu Kaprodi</option>
                    <option value="1">Menunggu Kalab</option>
                    <option value="2">Disetujui</option>
                    <option value="3">Ditolak</option>
                    <option value="4">Dibatalkan</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="button" id="btnResetBookingFilter" class="btn btn-sm btn-outline-secondary d-none">Reset</button>
            </div>
        </div>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle mb-0" id="bookingsTable">
                <thead class="table-light">
                    <tr>
                        <th class="text-start">Peminjam</th>
                        <th class="text-start">Tujuan Kegiatan</th>
                        <th class="text-start">Ruangan & Jadwal</th>
                        <th class="text-start">Status</th>
                        <th class="text-start" style="width: 140px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $isInternalUser = auth()->user()->isInternal();
                        $currentUserId = (string) auth()->id();
                        $nowTs = now();
                    @endphp
                    @foreach($bookings as $booking)
                        @php
                            $firstSlot = $booking->details->sortBy('start_datetime')->first();
                            $statusVal = $booking->status instanceof \App\Enums\BookingStatus ? $booking->status->value : (int) $booking->status;
                            $isOwner = (string) $booking->user_id === $currentUserId;
                            $hasNotStarted = $firstSlot ? $nowTs->lt(\Carbon\Carbon::parse($firstSlot->start_datetime)) : true;
                            $meetsDeadline = $firstSlot
                                ? ($isInternalUser
                                    ? \Carbon\Carbon::parse($firstSlot->start_datetime)->gt($nowTs)
                                    : $firstSlot->booking_date->copy()->startOfDay()->gte($nowTs->copy()->startOfDay()->addDays(2)))
                                : true;

                            $canCancel = $isOwner
                                && in_array($statusVal, [0, 1, 2])
                                && ($statusVal === 2 ? $meetsDeadline : $hasNotStarted);

                            $canChange = $isOwner
                                && $statusVal === 2
                                && $meetsDeadline;

                            $rowDates = $booking->details->map(fn($d) => $d->booking_date->toDateString())->unique()->join(',');
                            $rowRooms = $booking->details->pluck('room_id')->unique()->join(',');
                            $attCount = (int) ($booking->attachments_count ?? $booking->attachments?->count() ?? 0);
                        @endphp
                        <tr data-dates="{{ $rowDates }}" data-rooms="{{ $rowRooms }}" data-status="{{ $statusVal }}">
                            <td class="text-start">
                                <div class="fw-bold">{{ $booking->pic_name ?? $booking->requester_name }}</div>
                                @if($isInternalUser && $booking->user)
                                    <div class="small text-muted text-break">{{ $booking->user->email }}</div>
                                @endif
                            </td>
                            <td class="text-start" style="max-width: 240px;">
                                <div class="text-truncate" style="max-width: 230px;" title="{{ $booking->purpose }}">{{ Str::limit($booking->purpose, 50) }}</div>
                                @if($attCount > 0)
                                    <span class="badge text-bg-light border text-secondary mt-1">{{ $attCount }} Lampiran</span>
                                @endif
                            </td>
                            <td class="text-start">
                                @foreach($booking->details->take(2) as $dt)
                                    <div class="{{ !$loop->last ? 'mb-1' : '' }}">
                                        <span class="fw-semibold">{{ $dt->room ? $dt->room->labelWithCapacity() : ($dt->room_id ?? '') }}</span>
                                        <span class="small text-muted text-nowrap">({{ $dt->start_datetime->format('d/m/Y') }}, {{ $dt->start_datetime->format('H:i') }}-{{ $dt->end_datetime->format('H:i') }})</span>
                                    </div>
                                @endforeach
                                @if($booking->details->count() > 2)
                                    <span class="badge text-bg-light border text-secondary mt-1">+{{ $booking->details->count() - 2 }} ruangan lainnya</span>
                                @endif
                            </td>
                            <td class="text-start text-nowrap">
                                @if($statusVal === 2)
                                    <span class="badge text-bg-success">Disetujui</span>
                                @elseif($statusVal === 0)
                                    <span class="badge text-bg-warning">Menunggu Kaprodi</span>
                                @elseif($statusVal === 1)
                                    <span class="badge text-bg-primary">Menunggu Kalab</span>
                                @elseif($statusVal === 3)
                                    <span class="badge text-bg-danger">Ditolak</span>
                                @else
                                    <span class="badge text-bg-secondary">Dibatalkan</span>
                                @endif
                            </td>
                            <td class="text-start text-nowrap">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('bookings.show', $booking) }}">Detail</a>
                                    @if($canChange)
                                        <a class="btn btn-sm btn-outline-warning" href="{{ route('bookings.change', $booking) }}" title="Ubah Jadwal" aria-label="Ubah Jadwal">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                                <path d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708l-10 10a.5.5 0 0 1-.168.11l-5 2a.5.5 0 0 1-.65-.65l2-5a.5.5 0 0 1 .11-.168zM11.207 2.5 13.5 4.793 14.793 3.5 12.5 1.207zm1.586 3L10.5 3.207 4 9.707V10h.5a.5.5 0 0 1 .5.5v.5h.5a.5.5 0 0 1 .5.5v.5h.293zm-9.761 5.175-.106.106-1.528 3.821 3.821-1.528.106-.106A.5.5 0 0 1 5 12.5V12h-.5a.5.5 0 0 1-.5-.5V11h-.5a.5.5 0 0 1-.468-.325"/>
                                            </svg>
                                        </a>
                                    @endif
                                    @if($canCancel)
                                        <form method="post" action="{{ route('bookings.cancel', $booking) }}" class="d-inline m-0 p-0" data-confirm="Apakah Anda yakin ingin membatalkan peminjaman ini?">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Batal</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    if ($.fn.DataTable.isDataTable('#bookingsTable')) {
        $('#bookingsTable').DataTable().destroy();
    }

    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
        if (settings.nTable.id !== 'bookingsTable') {
            return true;
        }

        const rowNode = settings.aoData[dataIndex]?.nTr;
        if (!rowNode) {
            return true;
        }

        const $periodOpt = $('#bookingPeriodFilter option:selected');
        const periodVal = $('#bookingPeriodFilter').val();
        const roomVal = $('#bookingRoomFilter').val();
        const statusVal = $('#bookingStatusFilter').val();

        if (periodVal) {
            const pStart = $periodOpt.data('start');
            const pEnd = $periodOpt.data('end');
            const rowDates = (rowNode.getAttribute('data-dates') || '').split(',').filter(Boolean);
            const inPeriod = rowDates.some(function(d) {
                return d >= pStart && d <= pEnd;
            });
            if (!inPeriod) return false;
        }

        if (roomVal) {
            const rowRooms = (rowNode.getAttribute('data-rooms') || '').split(',').filter(Boolean);
            if (!rowRooms.includes(roomVal)) return false;
        }

        if (statusVal !== '') {
            const rowStatus = rowNode.getAttribute('data-status') || '';
            if (rowStatus !== statusVal) return false;
        }

        return true;
    });

    const table = $('#bookingsTable').DataTable({
        order: [],
        columnDefs: [
            { orderable: false, targets: [1, 2, 3, 4] }
        ]
    });

    function syncBookingResetBtn() {
        const hasFilter = $('#bookingPeriodFilter').val() !== ''
            || $('#bookingRoomFilter').val() !== ''
            || $('#bookingStatusFilter').val() !== '';
        $('#btnResetBookingFilter').toggleClass('d-none', !hasFilter);
    }

    $('#bookingPeriodFilter, #bookingRoomFilter, #bookingStatusFilter').on('change', function() {
        syncBookingResetBtn();
        table.draw();
    });

    $('#btnResetBookingFilter').on('click', function() {
        $('#bookingPeriodFilter, #bookingRoomFilter, #bookingStatusFilter').val('');
        syncBookingResetBtn();
        table.draw();
    });
});
</script>
@endpush
