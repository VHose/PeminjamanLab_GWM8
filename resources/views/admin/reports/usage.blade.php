@extends('layouts.app')

@section('content')
@php
    $exportParams = array_filter([
        'period_id' => $selectedPeriod?->id,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'room_id' => $selectedRoomId,
    ], static fn ($v) => $v !== null && $v !== '');
@endphp

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Laporan Penggunaan Ruangan Lab</h1>
        <p class="text-secondary small mb-0">
            Rentang laporan: <strong class="text-dark">{{ \App\Support\DateFormatter::shortDate($dateFrom) }}</strong> s/d <strong class="text-dark">{{ \App\Support\DateFormatter::shortDate($dateTo) }}</strong>
            ({{ $summary['operating_days'] }} hari operasional Senin-Sabtu)
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.reports.usage.excel', $exportParams) }}" class="btn btn-success fw-semibold" id="btnExportUsageExcel">
            Ekspor Excel (.xlsx)
        </a>
        <a href="{{ route('admin.reports.usage.print', $exportParams) }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary fw-semibold" id="btnPrintUsagePdf">
            Cetak / Simpan PDF
        </a>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-3">
        <form method="get" action="{{ route('admin.reports.usage') }}" class="row g-3 align-items-end" id="usageReportFilterForm">
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-secondary mb-1" for="reportPeriodFilter">Periode Semester</label>
                <select name="period_id" id="reportPeriodFilter" class="form-select form-select-sm">
                    <option value="">Rentang Kustom</option>
                    @foreach($allPeriods as $p)
                        <option value="{{ $p->id }}"
                                data-start="{{ $p->start_date->toDateString() }}"
                                data-end="{{ $p->end_date->toDateString() }}"
                                @selected($selectedPeriod && (int) $selectedPeriod->id === (int) $p->id)>
                            {{ $p->name }} @if($p->is_active) (Aktif) @endif
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1" for="reportDateFrom">Dari Tanggal</label>
                <input type="date" name="date_from" id="reportDateFrom" class="form-control form-control-sm" value="{{ $dateFrom }}">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1" for="reportDateTo">Sampai Tanggal</label>
                <input type="date" name="date_to" id="reportDateTo" class="form-control form-control-sm" value="{{ $dateTo }}">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-secondary mb-1" for="reportRoomFilter">Ruangan Lab</label>
                <select name="room_id" id="reportRoomFilter" class="form-select form-select-sm">
                    <option value="">Semua Ruangan ({{ $allRooms->count() }})</option>
                    @foreach($allRooms as $r)
                        <option value="{{ $r->id }}" @selected($selectedRoomId === $r->id)>{{ $r->labelWithCapacity() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1 fw-semibold">Terapkan</button>
                <a href="{{ route('admin.reports.usage') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body py-3">
                <div class="text-secondary small">Sesi Kuliah Aktif</div>
                <div class="h4 fw-bold text-dark mb-0 mt-1">{{ $summary['total_lecture_sessions'] }}</div>
                <div class="small text-secondary">{{ number_format($summary['total_lecture_hours'], 1) }} jam terpakai</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body py-3">
                <div class="text-secondary small">Peminjaman Disetujui</div>
                <div class="h4 fw-bold text-primary mb-0 mt-1">{{ $summary['total_approved_bookings'] }}</div>
                <div class="small text-secondary">{{ number_format($summary['total_booking_hours'], 1) }} jam terpakai</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body py-3">
                <div class="text-secondary small">Total Jam Terpakai</div>
                <div class="h4 fw-bold text-dark mb-0 mt-1">{{ number_format($summary['total_used_hours'], 1) }} jam</div>
                <div class="small text-secondary">Kuliah + peminjaman</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body py-3">
                <div class="text-secondary small">Rata-rata Utilisasi</div>
                <div class="h4 fw-bold text-success mb-0 mt-1">{{ number_format($summary['avg_utilization_pct'], 1) }}%</div>
                <div class="small text-secondary">Dari jam operasional 07:00-22:00</div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3">
        <h2 class="h5 fw-bold mb-0">Rekapitulasi Utilisasi per Ruangan</h2>
    </div>
    <div class="card-body p-3 table-responsive">
        <table class="table table-hover align-middle mb-0" id="usageSummaryTable">
            <thead class="table-light">
                <tr>
                    <th class="text-start">Ruangan Lab</th>
                    <th class="text-end">Sesi Kuliah</th>
                    <th class="text-end">Jam Kuliah</th>
                    <th class="text-end">Booking Disetujui</th>
                    <th class="text-end">Jam Booking</th>
                    <th class="text-end">Total Jam</th>
                    <th class="text-end">Utilisasi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($roomStats as $stat)
                    <tr>
                        <td class="text-start fw-semibold">{{ $stat['label'] }}</td>
                        <td class="text-end">{{ $stat['lecture_sessions'] }}</td>
                        <td class="text-end">{{ number_format($stat['lecture_hours'], 1) }}</td>
                        <td class="text-end">{{ $stat['approved_bookings'] }}</td>
                        <td class="text-end">{{ number_format($stat['booking_hours'], 1) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($stat['total_used_hours'], 1) }}</td>
                        <td class="text-end">
                            <span class="fw-semibold">{{ number_format($stat['utilization_pct'], 1) }}%</span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card shadow-sm border-0 mb-5">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h2 class="h5 fw-bold mb-0">Rincian Peminjaman pada Periode Ini ({{ $bookingDetails->count() }})</h2>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle mb-0" id="usageBookingsTable">
            <thead class="table-light">
                <tr>
                    <th class="text-start">Tanggal & Jam</th>
                    <th class="text-start">Ruangan</th>
                    <th class="text-start">Peminjam / PIC</th>
                    <th class="text-start">Tujuan Kegiatan</th>
                    <th class="text-start">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($bookingDetails as $dt)
                    <tr>
                        <td class="text-start text-nowrap" data-order="{{ $dt->booking_date->toDateString() }} {{ $dt->start_time }}">
                            <div class="fw-semibold">{{ \App\Support\DateFormatter::shortDate($dt->booking_date) }}</div>
                            <div class="small text-secondary">{{ substr((string) $dt->start_time, 0, 5) }} - {{ substr((string) $dt->end_time, 0, 5) }}</div>
                        </td>
                        <td class="text-start fw-semibold text-nowrap">{{ $dt->room ? $dt->room->labelWithCapacity() : $dt->room_id }}</td>
                        <td class="text-start">
                            <div class="fw-semibold">{{ $dt->booking?->requester_name ?? '-' }}</div>
                            @if($dt->booking?->user?->email)
                                <div class="small text-secondary">{{ $dt->booking->user->email }}</div>
                            @endif
                        </td>
                        <td class="text-start">{{ Str::limit((string) ($dt->booking?->purpose ?? '-'), 70) }}</td>
                        <td class="text-start text-nowrap">{{ $dt->status_label }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    $('#reportPeriodFilter').on('change', function () {
        const $opt = $(this).find('option:selected');
        const start = $opt.data('start');
        const end = $opt.data('end');
        if (start && end) {
            $('#reportDateFrom').val(start);
            $('#reportDateTo').val(end);
            if (typeof window.syncIndonesianDateInputs === 'function') {
                window.syncIndonesianDateInputs(document);
            }
        }
    });

    window.initAppDataTable('#usageBookingsTable', {
        order: [[0, 'asc']],
        language: {
            emptyTable: 'Belum ada data peminjaman ruangan pada rentang tanggal yang dipilih.'
        }
    });
});
</script>
@endpush
