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

@include('partials.visitor-status-alert', ['compact' => false])

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Periode Semester</label>
                <select id="bookingPeriodFilter" class="form-select form-select-sm">
                    <option value="">Semua Periode</option>
                    @foreach($allPeriods as $p)
                        <option value="{{ $p->id }}" data-start="{{ $p->start_date->toDateString() }}" data-end="{{ $p->end_date->toDateString() }}">
                            {{ $p->name }} @if($p->is_active) (Aktif) @endif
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
                    <option value="done">Selesai</option>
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
                        $currentUser = auth()->user();
                    @endphp
                    @foreach($bookings as $booking)
                        @php
                            $statusVal = $booking->statusValue();
                            $canCancel = $booking->canBeCancelledBy($currentUser);
                            $canChange = $booking->canBeChangedBy($currentUser);

                            $dateList = [];
                            foreach ($booking->details as $d) {
                                $dateList[$d->booking_date->toDateString()] = true;
                            }
                            $rowDates = implode(',', array_keys($dateList));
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
                                    @php
                                        if ($dt->room) {
                                            $dtRoomLabel = $dt->room->labelWithCapacity();
                                        } else {
                                            $dtRoomLabel = $dt->room_id ?? '';
                                        }
                                        $dtRowClass = 'mb-1';
                                        if ($loop->last) {
                                            $dtRowClass = '';
                                        }
                                    @endphp
                                    <div class="{{ $dtRowClass }}">
                                        <span class="fw-semibold">{{ $dtRoomLabel }}</span>
                                        <span class="small text-muted text-nowrap">({{ $dt->start_datetime->format('d/m/Y') }}, {{ $dt->start_datetime->format('H:i') }}-{{ $dt->end_datetime->format('H:i') }})</span>
                                    </div>
                                @endforeach
                                @if($booking->details->count() > 2)
                                    <span class="badge text-bg-light border text-secondary mt-1">+{{ $booking->details->count() - 2 }} ruangan lainnya</span>
                                @endif
                            </td>
                            <td class="text-start text-nowrap">
                                @if(in_array($statusVal, [2, 3], true))
                                    <span class="badge text-bg-success">Selesai</span>
                                @elseif($statusVal === 0)
                                    <span class="badge text-bg-warning">Menunggu Kaprodi</span>
                                @elseif($statusVal === 1)
                                    <span class="badge text-bg-primary">Menunggu Kalab</span>
                                @else
                                    <span class="badge text-bg-secondary">Dibatalkan</span>
                                @endif
                            </td>
                            <td class="text-start text-nowrap">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('bookings.show', $booking) }}">Detail</a>
                                    @if($canChange)
                                        <a class="btn btn-sm btn-outline-warning" href="{{ route('bookings.change', $booking) }}" title="Ubah Jadwal" aria-label="Ubah Jadwal">
                                            @include('partials.icon', ['name' => 'edit'])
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
    const table = window.initAppDataTable('#bookingsTable', {
        order: [],
        columnDefs: [
            { orderable: false, targets: [1, 2, 3, 4] }
        ]
    }, function(rowNode) {
        if (!window.matchesPeriodAndRoomFilter(rowNode, '#bookingPeriodFilter', '#bookingRoomFilter')) {
            return false;
        }

        const statusVal = $('#bookingStatusFilter').val();
        if (statusVal !== '') {
            const rowStatus = rowNode.getAttribute('data-status') || '';
            if (statusVal === 'done') {
                if (rowStatus !== '2' && rowStatus !== '3') return false;
            } else if (rowStatus !== statusVal) {
                return false;
            }
        }

        return true;
    });

    window.bindPeriodRoomTableFilters(table, {
        periodId: '#bookingPeriodFilter',
        roomId: '#bookingRoomFilter',
        extraFilterIds: ['#bookingStatusFilter'],
        resetBtnId: '#btnResetBookingFilter'
    });
});
</script>
@endpush
