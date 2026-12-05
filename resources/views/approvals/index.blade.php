@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Persetujuan Peminjaman Laboratorium</h1>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3">
        <div class="mb-3">
            <h2 class="h5 fw-bold mb-0">Daftar Pengajuan Menunggu Persetujuan ({{ $pendingBookings->count() }})</h2>
        </div>
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold text-secondary mb-1">Periode Semester</label>
                <select id="approvalPeriodFilter" class="form-select form-select-sm">
                    <option value="">Semua Periode</option>
                    @foreach($allPeriods as $p)
                        <option value="{{ $p->id }}" data-start="{{ $p->start_date->toDateString() }}" data-end="{{ $p->end_date->toDateString() }}">
                            {{ $p->name }} {{ $p->is_active ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold text-secondary mb-1">Ruangan Lab</label>
                <select id="approvalRoomFilter" class="form-select form-select-sm">
                    <option value="">Semua Ruangan</option>
                    @foreach($rooms as $r)
                        <option value="{{ $r->id }}">{{ $r->labelWithCapacity() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button type="button" id="btnResetApprovalFilter" class="btn btn-sm btn-outline-secondary d-none">Reset</button>
            </div>
        </div>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle mb-0" id="pendingBookingsTable">
                <thead class="table-light">
                    <tr>
                        <th class="text-start">Pemohon</th>
                        <th class="text-start">Tujuan Kegiatan</th>
                        <th class="text-start">Ruangan & Jadwal</th>
                        <th class="text-start" style="width: 150px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($pendingBookings as $booking)
                        @php
                            $bStatusVal = $booking->status instanceof \App\Enums\BookingStatus ? $booking->status->value : (int) $booking->status;
                            $rowDates = $booking->details->map(fn($d) => $d->booking_date->toDateString())->unique()->join(',');
                            $rowRooms = $booking->details->pluck('room_id')->unique()->join(',');
                            $qMeta = $bookingQueueMeta[$booking->id] ?? ['has_lock' => false, 'locked_until' => null, 'max_queue' => 1];
                        @endphp
                        <tr data-dates="{{ $rowDates }}" data-rooms="{{ $rowRooms }}">
                            <td>
                                <div class="fw-bold">{{ $booking->requester_name }}</div>
                                @if($booking->requester)
                                    <div class="small text-muted text-break">{{ $booking->requester->email }}</div>
                                @endif
                                <div class="small text-secondary">{{ $booking->created_at?->format('d/m/Y H:i') }}</div>
                                @if($isKaprodi && $isKalab)
                                    <span class="badge text-bg-light border text-secondary mt-1">{{ $bStatusVal === 0 ? 'Tahap Kaprodi' : 'Tahap Kalab' }}</span>
                                @endif
                            </td>
                            <td style="max-width: 260px;">
                                <div class="text-truncate" style="max-width: 250px;" title="{{ $booking->purpose }}">{{ Str::limit($booking->purpose, 55) }}</div>
                                @if($booking->type === \App\Constants\BookingType::RESCHEDULE && $booking->notes)
                                    <div class="small text-danger text-truncate mt-1" style="max-width: 250px;">Alasan: {{ $booking->notes }}</div>
                                @endif
                                @if($booking->attachments && $booking->attachments->isNotEmpty())
                                    <span class="badge text-bg-light border text-secondary mt-1">Lihat Lampiran di Detail</span>
                                @endif
                            </td>
                            <td>
                                @foreach($booking->details->take(2) as $dt)
                                    <div class="{{ !$loop->last ? 'mb-1' : '' }}">
                                        <span class="fw-semibold">{{ $dt->room ? $dt->room->labelWithCapacity() : ($dt->room_id ?? '-') }}</span>
                                        <span class="small text-muted text-nowrap">({{ $dt->start_datetime->format('d/m/Y') }}, {{ $dt->start_datetime->format('H:i') }}-{{ $dt->end_datetime->format('H:i') }})</span>
                                    </div>
                                @endforeach
                                @if($booking->details->count() > 2)
                                    <span class="badge text-bg-light border text-secondary mt-1">+{{ $booking->details->count() - 2 }} ruangan lainnya</span>
                                @endif
                                @if($qMeta['has_lock'] && $qMeta['locked_until'])
                                    <div><span class="badge text-bg-danger mt-1">Terkunci Antrean s/d {{ $qMeta['locked_until']->format('d/m H:i') }}</span></div>
                                @elseif(($qMeta['max_queue'] ?? 1) > 1)
                                    <div><span class="badge text-bg-warning text-dark mt-1">Antrean #{{ $qMeta['max_queue'] }}</span></div>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <a href="{{ route('bookings.show', $booking) }}" class="btn btn-sm btn-primary fw-semibold">Detail & Proses</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
        </table>
    </div>
</div>

@push('scripts')
<script>
$(document).ready(function() {
    if ($.fn.DataTable.isDataTable('#pendingBookingsTable')) {
        $('#pendingBookingsTable').DataTable().destroy();
    }

    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
        if (settings.nTable.id !== 'pendingBookingsTable') {
            return true;
        }

        const rowNode = settings.aoData[dataIndex]?.nTr;
        if (!rowNode) {
            return true;
        }

        const $periodOpt = $('#approvalPeriodFilter option:selected');
        const periodVal = $('#approvalPeriodFilter').val();
        const roomVal = $('#approvalRoomFilter').val();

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

        return true;
    });

    const table = $('#pendingBookingsTable').DataTable({
        order: [],
        language: {
            emptyTable: "Tidak ada pengajuan yang sedang menunggu persetujuan Anda saat ini.",
            zeroRecords: "Tidak ada pengajuan yang cocok."
        },
        columnDefs: [
            { orderable: false, targets: [1, 2, 3] }
        ]
    });

    function syncApprovalResetBtn() {
        const hasFilter = $('#approvalPeriodFilter').val() !== ''
            || $('#approvalRoomFilter').val() !== '';
        $('#btnResetApprovalFilter').toggleClass('d-none', !hasFilter);
    }

    $('#approvalPeriodFilter, #approvalRoomFilter').on('change', function() {
        syncApprovalResetBtn();
        table.draw();
    });

    $('#btnResetApprovalFilter').on('click', function() {
        $('#approvalPeriodFilter, #approvalRoomFilter').val('');
        syncApprovalResetBtn();
        table.draw();
    });
});
</script>
@endpush
@endsection
