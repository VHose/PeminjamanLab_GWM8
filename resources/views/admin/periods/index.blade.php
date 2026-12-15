@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Periode Semester & Kalender Akademik</h1>
    </div>
    <a href="{{ route('admin.periods.create') }}" class="btn btn-primary">
        + Tambah Periode
    </a>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h2 class="h6 fw-bold mb-1">Daftar Periode Semester Akademik</h2>
            </div>
        </div>

        <table class="table table-hover align-middle border text-nowrap mb-0" id="periodsTable">
            <thead class="table-light">
                <tr>
                    <th class="text-start">Nama Periode</th>
                    <th class="text-start">Rentang Kuliah (start - end)</th>
                    <th class="text-start">Rentang UTS</th>
                    <th class="text-start">Rentang UAS</th>
                    <th class="text-start">Hari Libur</th>
                    <th class="text-start">Jadwal Kuliah</th>
                    <th class="text-start">Status</th>
                    <th class="text-start">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($periods as $p)
                    <tr class="@if($p->is_active) table-success bg-opacity-10 @endif">
                        <td>
                            <span class="fw-bold">{{ $p->name }}</span>
                        </td>
                        <td>
                            {{ \App\Support\DateFormatter::shortDate($p->start_date) }} - {{ \App\Support\DateFormatter::shortDate($p->end_date) }}
                            <div class="small text-secondary">{{ $p->start_date->translatedFormat('l') }}</div>
                        </td>
                        <td>
                            @if($p->uts_start && $p->uts_end)
                                <div class="d-inline-block text-center lh-sm">
                                    <div>{{ \App\Support\DateFormatter::shortDate($p->uts_start) }}</div>
                                    <div class="text-secondary">-</div>
                                    <div>{{ \App\Support\DateFormatter::shortDate($p->uts_end) }}</div>
                                </div>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>
                            @if($p->uas_start && $p->uas_end)
                                <div class="d-inline-block text-center lh-sm">
                                    <div>{{ \App\Support\DateFormatter::shortDate($p->uas_start) }}</div>
                                    <div class="text-secondary">-</div>
                                    <div>{{ \App\Support\DateFormatter::shortDate($p->uas_end) }}</div>
                                </div>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>
                            <span>Libur ({{ $p->holidays_count }})</span>
                        </td>
                        <td>
                            <span class="badge text-bg-light border">{{ $p->schedules_count }} Jadwal</span>
                        </td>
                        <td>
                            @if($p->is_active)
                                <span class="badge bg-success">Aktif</span>
                            @else
                                <span class="badge bg-secondary">Nonaktif</span>
                            @endif
                        </td>
                        <td>
                            <div class="d-inline-flex gap-1 align-items-center">
                                <a href="{{ route('admin.periods.edit', $p) }}" class="btn btn-sm btn-outline-secondary" title="Ubah" aria-label="Ubah">
                                    @include('partials.icon', ['name' => 'edit'])
                                </a>
                                @if($p->is_active)
                                    <form method="post" action="{{ route('admin.periods.destroy', $p) }}" class="d-inline m-0" data-confirm="Nonaktifkan periode semester ini?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Nonaktifkan" aria-label="Nonaktifkan">
                                            @include('partials.icon', ['name' => 'close'])
                                        </button>
                                    </form>
                                @else
                                    <form method="post" action="{{ route('admin.periods.toggle', $p) }}" class="d-inline m-0" data-confirm="Aktifkan periode {{ $p->name }} sebagai periode berjalan?">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Aktifkan" aria-label="Aktifkan">
                                            @include('partials.icon', ['name' => 'check'])
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if(method_exists($periods, 'hasPages') && $periods->hasPages())
            <div class="mt-3">
                {{ $periods->links() }}
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
$(document).ready(function() {
    window.initAppDataTable('#periodsTable', {
        ordering: false
    });
});
</script>
@endpush
@endsection
