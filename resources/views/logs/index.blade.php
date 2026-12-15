@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Log Audit & Riwayat Aktivitas</h1>
    </div>
    @if(auth()->user()->hasRole('Kepala_Lab', 'Admin'))
        <a href="{{ route('admin.reports.usage') }}" class="btn btn-outline-primary btn-sm fw-semibold">
            Laporan Penggunaan & Ekspor
        </a>
    @endif
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Aksi / Tindakan</label>
                <select id="logActionFilter" class="form-select form-select-sm">
                    <option value="">Semua Aksi</option>
                    @foreach($actionList as $act)
                        <option value="{{ $act }}">
                            {{ ucfirst(str_replace('_', ' ', $act)) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Dari Tanggal</label>
                <input type="date" id="logDateFromFilter" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Sampai Tanggal</label>
                <input type="date" id="logDateToFilter" class="form-control form-control-sm">
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="button" id="btnResetLogFilter" class="btn btn-sm btn-outline-secondary d-none">Reset</button>
            </div>
        </div>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle text-nowrap mb-0" id="logsTable">
            <thead class="table-light">
                <tr>
                    <th class="text-start" style="width: 170px;">Waktu</th>
                    <th class="text-start" style="width: 220px;">Pengguna</th>
                    <th class="text-start" style="width: 150px;">Aksi</th>
                    <th class="text-start">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($logs as $log)
                    @php
                        $logDateIso = \Carbon\Carbon::parse($log->created_at)->format('Y-m-d');
                        $logSortTs = \Carbon\Carbon::parse($log->created_at)->format('Y-m-d H:i:s');
                    @endphp
                    <tr data-action="{{ $log->action }}" data-date="{{ $logDateIso }}">
                        <td class="small text-secondary text-start" data-order="{{ $logSortTs }}">{{ \App\Support\DateFormatter::shortDateTime($log->created_at, true, true) }}</td>
                        <td class="text-start">
                            @if($log->user)
                                <div class="fw-semibold">{{ $log->user->name }}</div>
                                <div class="small text-secondary">{{ str_replace('_', ' ', $log->user->roles->first()?->name ?? 'User') }}</div>
                            @else
                                <span class="text-secondary fw-semibold">Sistem Otomatis</span>
                            @endif
                        </td>
                        <td class="text-start">
                            @if($log->action === 'create')
                                <span class="fw-semibold text-primary">Tambah</span>
                            @elseif($log->action === 'update' || $log->action === 'update_roles')
                                <span class="fw-semibold text-secondary">Ubah</span>
                            @elseif($log->action === 'delete')
                                <span class="fw-semibold text-danger">Hapus</span>
                            @elseif($log->action === 'approve')
                                <span class="fw-semibold text-success">Setujui</span>
                            @elseif($log->action === 'reject')
                                <span class="fw-semibold text-danger">Tolak</span>
                            @elseif($log->action === 'cancel')
                                <span class="fw-semibold text-warning-emphasis">Batal</span>
                            @elseif($log->action === 'reschedule')
                                <span class="fw-semibold text-warning-emphasis">Ubah Jadwal</span>
                            @elseif($log->action === 'auto_reject')
                                <span class="fw-semibold text-dark">Auto Tolak H-2</span>
                            @else
                                <span class="fw-semibold text-secondary">{{ str_replace('_', ' ', $log->action) }}</span>
                            @endif
                        </td>
                        <td class="small text-start">{{ $log->description ?? '-' }}</td>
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
    const table = window.initAppDataTable('#logsTable', {
        order: [[0, 'desc']],
        columnDefs: [
            { orderable: false, targets: [2, 3] }
        ]
    }, function(rowNode) {
        const actionVal = $('#logActionFilter').val();
        const dateFrom = $('#logDateFromFilter').val();
        const dateTo = $('#logDateToFilter').val();

        if (actionVal !== '') {
            const rowAction = rowNode.getAttribute('data-action') || '';
            if (rowAction !== actionVal) return false;
        }

        const rowDate = rowNode.getAttribute('data-date') || '';
        if (dateFrom && rowDate < dateFrom) return false;
        if (dateTo && rowDate > dateTo) return false;

        return true;
    });

    function syncLogResetBtn() {
        const hasFilter = $('#logActionFilter').val() !== ''
            || $('#logDateFromFilter').val() !== ''
            || $('#logDateToFilter').val() !== '';
        $('#btnResetLogFilter').toggleClass('d-none', !hasFilter);
    }

    $('#logActionFilter, #logDateFromFilter, #logDateToFilter').on('change', function() {
        syncLogResetBtn();
        table.draw();
    });

    $('#btnResetLogFilter').on('click', function() {
        $('#logActionFilter, #logDateFromFilter, #logDateToFilter').val('');
        if (typeof window.syncIndonesianDateInputs === 'function') {
            window.syncIndonesianDateInputs(document);
        }
        syncLogResetBtn();
        table.draw();
    });
});
</script>
@endpush
