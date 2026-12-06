@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Jadwal Kelas Reguler</h1>
    </div>
    <a class="btn btn-primary" href="{{ route('sections.create') }}">+ Tambah Jadwal Kelas</a>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Periode Semester</label>
                <select id="sectionPeriodFilter" class="form-select form-select-sm" data-default="{{ $activePeriodId }}">
                    @foreach($allPeriods as $p)
                        <option value="{{ $p->id }}" @selected((int) $activePeriodId === (int) $p->id)>
                            {{ $p->name }} {{ $p->is_active ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-secondary mb-1">Hari</label>
                <select id="sectionDayFilter" class="form-select form-select-sm">
                    <option value="">Semua Hari</option>
                    @foreach([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat'] as $dayVal => $dayLabel)
                        <option value="{{ $dayVal }}">{{ $dayLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Ruangan Lab</label>
                <select id="sectionRoomFilter" class="form-select form-select-sm">
                    <option value="">Semua Ruangan</option>
                    @foreach($rooms as $r)
                        <option value="{{ $r->id }}">{{ $r->code ?? $r->id }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-secondary mb-1">Status</label>
                <select id="sectionStatusFilter" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="1">Aktif</option>
                    <option value="0">Nonaktif</option>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="button" id="btnResetSectionFilter" class="btn btn-sm btn-outline-secondary d-none">Reset</button>
            </div>
        </div>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle text-nowrap mb-0" id="sectionsTable">
            <thead class="table-light">
                <tr>
                    <th class="text-start">Prodi</th>
                    <th class="text-start">Kelas</th>
                    <th class="text-start">Mata Kuliah</th>
                    <th class="text-start">Ruangan</th>
                    <th class="text-start">Hari</th>
                    <th class="text-start">Waktu</th>
                    <th class="text-start">Dosen / Pengajar</th>
                    <th class="text-start">Status</th>
                    <th class="text-start" style="width: 140px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];
                    $sectionTypesByCourse = [];
                    foreach ($sections as $secItem) {
                        $tVal = $secItem->type instanceof \App\Enums\ScheduleType ? $secItem->type->value : (int) $secItem->type;
                        $sectionTypesByCourse["{$secItem->period_id}|{$secItem->course_id}"][$tVal] = true;
                    }
                @endphp
                @foreach($sections as $section)
                    @php
                        $secHasBothTypes = count($sectionTypesByCourse["{$section->period_id}|{$section->course_id}"] ?? []) > 1;
                        $isDeactivated = $section->isDeactivated();
                    @endphp
                    <tr class="{{ $isDeactivated ? 'table-light text-muted' : '' }}" data-period="{{ $section->period_id }}" data-day="{{ $section->day_of_week }}" data-room="{{ $section->room_id }}" data-status="{{ $isDeactivated ? '0' : '1' }}">
                        <td>
                            <span class="badge" style="background-color: {{ $section->course->studyProgram->color_hex ?? '#ccc' }}; color: #000;">
                                {{ $section->course->studyProgram->id ?? '-' }}
                            </span>
                        </td>
                        <td>
                            <span class="badge text-bg-light border">{{ $section->class_code }}</span>
                        </td>
                        <td>
                            <div class="fw-bold">{{ $section->displayCourseName($secHasBothTypes) }}</div>
                            <div class="small text-muted">
                                {{ $section->course->id ?? '-' }}
                                @if($isDeactivated)
                                    <span class="text-danger ms-1">({{ $section->notes }})</span>
                                @endif
                            </div>
                        </td>
                        <td class="fw-bold">{{ $section->room->code ?? '-' }}</td>
                        <td>{{ $dayNames[$section->day_of_week] ?? $section->day_of_week }}</td>
                        <td>{{ substr($section->start_time, 0, 5) }} - {{ substr($section->end_time, 0, 5) }}</td>
                        <td>{{ $section->lecturer?->name ?? '-' }}</td>
                        <td>
                            @if($isDeactivated)
                                <span class="badge bg-secondary">Nonaktif</span>
                            @else
                                <span class="badge bg-success">Aktif</span>
                            @endif
                        </td>
                        <td>
                            <div class="d-inline-flex gap-1 align-items-center">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('sections.edit', $section) }}" title="Ubah" aria-label="Ubah">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                        <path d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708l-10 10a.5.5 0 0 1-.168.11l-5 2a.5.5 0 0 1-.65-.65l2-5a.5.5 0 0 1 .11-.168zM11.207 2.5 13.5 4.793 14.793 3.5 12.5 1.207zm1.586 3L10.5 3.207 4 9.707V10h.5a.5.5 0 0 1 .5.5v.5h.5a.5.5 0 0 1 .5.5v.5h.293zm-9.761 5.175-.106.106-1.528 3.821 3.821-1.528.106-.106A.5.5 0 0 1 5 12.5V12h-.5a.5.5 0 0 1-.5-.5V11h-.5a.5.5 0 0 1-.468-.325"/>
                                    </svg>
                                </a>
                                <form method="post" action="{{ route('sections.toggle', $section) }}" class="d-inline m-0" data-confirm="{{ $isDeactivated ? 'Aktifkan kembali jadwal kelas ini?' : 'Nonaktifkan jadwal kelas ini? Sesi pertemuan akan ditandai Kelas dinonaktifkan.' }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $isDeactivated ? 'btn-outline-success' : 'btn-outline-danger' }}" title="{{ $isDeactivated ? 'Aktifkan' : 'Nonaktifkan' }}" aria-label="{{ $isDeactivated ? 'Aktifkan' : 'Nonaktifkan' }}">
                                        @if($isDeactivated)
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                                <path d="M12.736 3.97a.733.733 0 0 1 1.047 0c.286.289.29.756.01 1.05L7.88 12.01a.733.733 0 0 1-1.065.02L3.217 8.384a.757.757 0 0 1 0-1.06.733.733 0 0 1 1.047 0l3.052 3.093 5.4-6.425z"/>
                                            </svg>
                                        @else
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                                <path d="M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8z"/>
                                            </svg>
                                        @endif
                                    </button>
                                </form>
                                @if($isDeactivated)
                                    <form method="post" action="{{ route('sections.destroy', $section) }}" class="d-inline m-0" data-confirm="Jadwal ini sudah nonaktif. Hapus permanen jadwal kelas beserta sesi pertemuannya?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus Permanen" aria-label="Hapus Permanen">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                                <path d="M5.5 5.5A.5.5 0 0 1 6 6v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m2.5 0a.5.5 0 0 1 .5.5v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m3 .5a.5.5 0 0 0-1 0v6a.5.5 0 0 0 1 0z"/>
                                                <path d="M14.5 3a1 1 0 0 1-1 1H13v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4h-.5a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1H6a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1h3.5a1 1 0 0 1 1 1zM4.118 4 4 4.059V13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V4.059L11.882 4zM2.5 3h11V2h-11z"/>
                                            </svg>
                                        </button>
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
    const STATE_KEY = 'sections_ui_state_v1';
    const RESTORE_FLAG_KEY = 'sections_restore_state_v1';

    if ($.fn.DataTable.isDataTable('#sectionsTable')) {
        $('#sectionsTable').DataTable().destroy();
    }

    function setSelectIfValid(selector, value) {
        const el = document.querySelector(selector);
        if (!el || value === undefined || value === null) return false;
        const valStr = String(value);
        const exists = Array.from(el.options).some(opt => opt.value === valStr);
        if (exists) {
            el.value = valStr;
            return true;
        }
        return false;
    }

    let shouldRestore = sessionStorage.getItem(RESTORE_FLAG_KEY) === '1';
    sessionStorage.removeItem(RESTORE_FLAG_KEY);

    if (!shouldRestore && document.referrer) {
        try {
            const refPath = new URL(document.referrer, window.location.origin).pathname;
            if (refPath.startsWith('/sections/') && refPath !== '/sections') {
                shouldRestore = true;
            }
        } catch (e) {}
    }

    let savedState = null;
    if (shouldRestore) {
        try {
            savedState = JSON.parse(sessionStorage.getItem(STATE_KEY) || 'null');
        } catch (e) {
            savedState = null;
        }
    } else {
        sessionStorage.removeItem(STATE_KEY);
    }

    if (savedState) {
        setSelectIfValid('#sectionPeriodFilter', savedState.period);
        setSelectIfValid('#sectionDayFilter', savedState.day);
        setSelectIfValid('#sectionRoomFilter', savedState.room);
        setSelectIfValid('#sectionStatusFilter', savedState.status);
    }

    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
        if (settings.nTable.id !== 'sectionsTable') {
            return true;
        }
        const rowNode = settings.aoData[dataIndex]?.nTr;
        if (!rowNode) {
            return true;
        }

        const periodVal = String($('#sectionPeriodFilter').val() || '');
        const dayVal = $('#sectionDayFilter').val();
        const roomVal = $('#sectionRoomFilter').val();
        const statusVal = $('#sectionStatusFilter').val();

        if (periodVal !== '') {
            if ((rowNode.getAttribute('data-period') || '') !== periodVal) return false;
        }
        if (dayVal !== '') {
            if ((rowNode.getAttribute('data-day') || '') !== dayVal) return false;
        }
        if (roomVal !== '') {
            if ((rowNode.getAttribute('data-room') || '') !== roomVal) return false;
        }
        if (statusVal !== '') {
            if ((rowNode.getAttribute('data-status') || '') !== statusVal) return false;
        }

        return true;
    });

    const table = $('#sectionsTable').DataTable({
        order: (savedState && Array.isArray(savedState.order)) ? savedState.order : [],
        pageLength: (savedState && Number.isInteger(savedState.pageLen)) ? savedState.pageLen : 10,
        columnDefs: [
            { orderable: false, targets: [0, 1, 3, 4, 5, 6, 7, 8] }
        ]
    });

    function saveSectionsState() {
        try {
            sessionStorage.setItem(STATE_KEY, JSON.stringify({
                period: String($('#sectionPeriodFilter').val() || ''),
                day: String($('#sectionDayFilter').val() || ''),
                room: String($('#sectionRoomFilter').val() || ''),
                status: String($('#sectionStatusFilter').val() || ''),
                search: table.search() || '',
                page: table.page(),
                pageLen: table.page.len(),
                order: table.order(),
                scrollY: window.scrollY || 0
            }));
        } catch (e) {}
    }

    function syncSectionResetBtn() {
        const defaultPeriod = String($('#sectionPeriodFilter').data('default') || '');
        const hasFilter = String($('#sectionPeriodFilter').val() || '') !== defaultPeriod
            || $('#sectionDayFilter').val() !== ''
            || $('#sectionRoomFilter').val() !== ''
            || $('#sectionStatusFilter').val() !== ''
            || (table.search() || '') !== '';
        $('#btnResetSectionFilter').toggleClass('d-none', !hasFilter);
    }

    if (savedState) {
        if (typeof savedState.search === 'string' && savedState.search !== '') {
            table.search(savedState.search);
        }
        table.draw(false);
        if (Number.isInteger(savedState.page) && savedState.page > 0) {
            const pageInfo = table.page.info();
            const maxPage = Math.max(0, pageInfo.pages - 1);
            const targetPage = Math.min(savedState.page, maxPage);
            if (targetPage > 0) {
                table.page(targetPage).draw('page');
            }
        }
    }
    syncSectionResetBtn();
    saveSectionsState();

    if (savedState && typeof savedState.scrollY === 'number' && savedState.scrollY > 0) {
        requestAnimationFrame(() => window.scrollTo(0, savedState.scrollY));
    }

    $('#sectionsTable').on('search.dt page.dt length.dt order.dt', function() {
        syncSectionResetBtn();
        saveSectionsState();
    });

    $('#sectionPeriodFilter, #sectionDayFilter, #sectionRoomFilter, #sectionStatusFilter').on('change', function() {
        syncSectionResetBtn();
        table.draw();
        saveSectionsState();
    });

    $('#btnResetSectionFilter').on('click', function() {
        const defaultPeriod = String($('#sectionPeriodFilter').data('default') || '');
        $('#sectionPeriodFilter').val(defaultPeriod);
        $('#sectionDayFilter, #sectionRoomFilter, #sectionStatusFilter').val('');
        table.search('').draw();
        syncSectionResetBtn();
        sessionStorage.removeItem(STATE_KEY);
        sessionStorage.removeItem(RESTORE_FLAG_KEY);
    });

    // Tandai agar search, filter, halaman, & scroll tetap tersimpan setelah Ubah / Nonaktifkan / Aktifkan / Hapus
    $('#sectionsTable').on('click', 'a[href]', function() {
        saveSectionsState();
        sessionStorage.setItem(RESTORE_FLAG_KEY, '1');
    });

    document.addEventListener('submit', function(e) {
        const form = e.target.closest('#sectionsTable form');
        if (!form || e.defaultPrevented) {
            return;
        }
        saveSectionsState();
        sessionStorage.setItem(RESTORE_FLAG_KEY, '1');
    });
});
</script>
@endpush
