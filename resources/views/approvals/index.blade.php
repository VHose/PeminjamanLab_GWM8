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
                            {{ $p->name }} @if($p->is_active) (Aktif) @endif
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
                            $bStatusVal = $booking->statusValue();
                            $dateList = [];
                            foreach ($booking->details as $d) {
                                $dateList[$d->booking_date->toDateString()] = true;
                            }
                            $rowDates = implode(',', array_keys($dateList));
                            $rowRooms = $booking->details->pluck('room_id')->unique()->join(',');
                            $qMeta = $bookingQueueMeta[$booking->id] ?? ['has_lock' => false, 'locked_until' => null, 'max_queue' => 1];
                        @endphp
                        <tr data-dates="{{ $rowDates }}" data-rooms="{{ $rowRooms }}">
                            <td>
                                <div class="fw-bold">{{ $booking->requester_name }}</div>
                                @if($booking->user)
                                    <div class="small text-muted text-break">{{ $booking->user->email }}</div>
                                @endif
                                <div class="small text-secondary">{{ \App\Support\DateFormatter::shortDateTime($booking->created_at) }}</div>
                                @if($booking->parent_booking_id)
                                    <div class="small fw-semibold text-primary mt-1">Ubah Jadwal (#{{ $booking->parent_booking_id }})</div>
                                @endif
                                @if($isKaprodi && $isKalab)
                                    @if($bStatusVal === 0)
                                        <div class="small text-secondary mt-1">Tahap Kaprodi</div>
                                    @else
                                        <div class="small text-secondary mt-1">Tahap Kalab</div>
                                    @endif
                                @endif
                            </td>
                            <td style="max-width: 260px;">
                                <div class="text-truncate" style="max-width: 250px;" title="{{ $booking->purpose }}">{{ Str::limit($booking->purpose, 55) }}</div>
                                @if($booking->decision_note)
                                    <div class="small text-danger text-truncate mt-1" style="max-width: 250px;">Catatan: {{ $booking->decision_note }}</div>
                                @endif
                                @php
                                    $effectiveAtt = $booking->effectiveAttachments()->first();
                                @endphp
                                @if($effectiveAtt)
                                    <div class="mt-1">
                                        <a href="{{ route('bookings.attachments.show', [$booking, $effectiveAtt]) }}" target="_blank" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 py-0 px-2" title="Lihat Lampiran: {{ $effectiveAtt->original_name }}" aria-label="Lihat Lampiran">
                                            @include('partials.icon', ['name' => 'paperclip', 'size' => 13])
                                            <span>Lihat Lampiran</span>
                                        </a>
                                    </div>
                                @endif
                            </td>
                            <td>
                                @foreach($booking->details->take(2) as $dt)
                                    @php
                                        if ($dt->room) {
                                            $roomLabel = $dt->room->labelWithCapacity();
                                        } else {
                                            $roomLabel = $dt->room_id ?? '-';
                                        }
                                        $rowClass = 'mb-1';
                                        if ($loop->last) {
                                            $rowClass = '';
                                        }
                                    @endphp
                                    <div class="{{ $rowClass }}">
                                        <span class="fw-semibold">{{ $roomLabel }}</span>
                                        <span class="small text-muted text-nowrap">({{ \App\Support\DateFormatter::shortDate($dt->start_datetime) }}, {{ $dt->start_datetime->format('H:i') }}-{{ $dt->end_datetime->format('H:i') }})</span>
                                    </div>
                                @endforeach
                                @if($booking->details->count() > 2)
                                    <div class="small text-secondary mt-1">+{{ $booking->details->count() - 2 }} ruangan lainnya</div>
                                @endif
                                @if($qMeta['has_lock'] && $qMeta['locked_until'])
                                    <div class="small fw-semibold text-danger mt-1">Terkunci Antrean s/d {{ \App\Support\DateFormatter::shortDateTime($qMeta['locked_until'], false) }}</div>
                                @elseif(($qMeta['max_queue'] ?? 1) > 1)
                                    <div class="small fw-semibold text-warning-emphasis mt-1">Antrean #{{ $qMeta['max_queue'] }}</div>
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
    const table = window.initAppDataTable('#pendingBookingsTable', {
        order: [],
        language: {
            emptyTable: "Tidak ada pengajuan yang sedang menunggu persetujuan Anda saat ini.",
            zeroRecords: "Tidak ada pengajuan yang cocok."
        },
        columnDefs: [
            { orderable: false, targets: [1, 2, 3] }
        ]
    }, function(rowNode) {
        return window.matchesPeriodAndRoomFilter(rowNode, '#approvalPeriodFilter', '#approvalRoomFilter');
    });

    window.bindPeriodRoomTableFilters(table, {
        periodId: '#approvalPeriodFilter',
        roomId: '#approvalRoomFilter',
        resetBtnId: '#btnResetApprovalFilter'
    });
});
</script>
@endpush
@endsection
