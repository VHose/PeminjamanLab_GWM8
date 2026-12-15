@extends('layouts.app')

@section('content')
<div class="row align-items-center mb-4">
    <div class="col-md-8">
        <h1 class="h3 fw-bold mb-1">Jadwal Penggunaan Ruangan Lab GWM Lantai 8</h1>
        @php
            $holidayBadgeClass = 'badge bg-danger ms-1';
            if (!($selectedDayInfo && $selectedDayInfo['is_holiday'])) {
                $holidayBadgeClass .= ' d-none';
            }
            $periodWrapperClass = '';
            if (!$period) {
                $periodWrapperClass = 'd-none';
            }
        @endphp
        <p class="text-secondary mb-0">
            Tanggal: <span class="fw-semibold text-dark" id="headerScheduleDate">{{ $date->translatedFormat('l, d F Y') }}</span>
            <span class="{{ $holidayBadgeClass }}" id="headerHolidayBadge">
                Libur: {{ $selectedDayInfo['holiday_note'] ?? 'Hari Libur' }}
            </span>
            <span id="headerPeriodWrapper" class="{{ $periodWrapperClass }}">
                | Periode: <span id="headerPeriodName">{{ $period?->name }}</span>
            </span>
        </p>
    </div>
    <div class="col-md-4 text-md-end mt-3 mt-md-0">
        @auth
            @if(!auth()->user()->isInternal() && (auth()->user()->status !== 'active' || !auth()->user()->is_active))
                <button class="btn btn-secondary" disabled title="Menunggu persetujuan akun dari Kepala Lab / Staf Lab">Menunggu Persetujuan</button>
            @else
                <a class="btn btn-primary" href="{{ route('bookings.create') }}">Ajukan Peminjaman Ruangan</a>
            @endif
        @else
            <a class="btn btn-primary" href="{{ route('login') }}">Masuk untuk Meminjam</a>
        @endauth
    </div>
</div>

@include('partials.visitor-status-alert', ['compact' => true])

@auth
    @if($pendingVisitorCount > 0)
        <div class="alert alert-warning d-flex justify-content-between align-items-center mb-4 shadow-sm">
            <div><strong>Pemberitahuan Pendaftar Baru:</strong> Terdapat <strong>{{ $pendingVisitorCount }} akun visitor baru</strong> yang menunggu persetujuan Anda.</div>
            <a href="{{ route('admin.users.index', ['tab' => 'visitors', 'status' => 'pending']) }}" class="btn btn-sm btn-warning text-dark fw-bold text-nowrap ms-3">Tinjau & Setujui</a>
        </div>
    @endif
@endauth

@php
    $floorplanZones = [
        ['id' => 'PROG2',   'x' => 24,  'y' => 93,  'w' => 98,  'h' => 168],
        ['id' => 'PROG1',   'x' => 124, 'y' => 72,  'w' => 92,  'h' => 172],
        ['id' => 'Network', 'x' => 219, 'y' => 93,  'w' => 90,  'h' => 151],
        ['id' => 'INT2',    'x' => 173, 'y' => 295, 'w' => 136, 'h' => 144],
        ['id' => 'INT1',    'x' => 312, 'y' => 295, 'w' => 91,  'h' => 144],
        ['id' => 'ADV4',    'x' => 406, 'y' => 295, 'w' => 89,  'h' => 145],
        ['id' => 'ADV3',    'x' => 498, 'y' => 295, 'w' => 88,  'h' => 146],
        ['id' => 'DB',      'x' => 778, 'y' => 296, 'w' => 91,  'h' => 149],
        ['id' => 'MMD',     'x' => 871, 'y' => 297, 'w' => 104, 'h' => 201],
        ['id' => 'ENT1',    'x' => 28,  'y' => 487, 'w' => 98,  'h' => 91],
        ['id' => 'ENT2',    'x' => 129, 'y' => 487, 'w' => 86,  'h' => 124],
        ['id' => 'ADV1',    'x' => 313, 'y' => 489, 'w' => 89,  'h' => 140],
        ['id' => 'ADV2',    'x' => 405, 'y' => 489, 'w' => 85,  'h' => 143],
    ];
    $roomsByIdMap = $allRooms->keyBy('id');
@endphp

<div class="card mb-4 shadow-sm border-0" id="floorplanCard">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center gap-2">
        <h2 class="h5 mb-0 fw-bold">Denah Laboratorium Komputer GWM Lantai 8</h2>
        <button type="button" id="btnToggleFloorplan" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center floorplan-toggle-btn" aria-expanded="true" aria-controls="floorplanCollapseBody" aria-label="Sembunyikan denah" title="Sembunyikan denah">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 10l4-4 4 4"/>
            </svg>
        </button>
    </div>
    <div id="floorplanCollapseBody" class="card-body p-3 bg-light">
        <div class="floorplan-stage shadow-sm rounded border bg-white p-2 mx-auto">
            <div class="floorplan-canvas-wrap">
                <img src="{{ asset('images/denah-lantai-8.png') }}" alt="Denah Laboratorium Komputer GWM Lantai 8" width="1024" height="765" fetchpriority="high" class="img-fluid rounded d-block w-100 h-auto">
                <svg class="floorplan-svg-overlay" viewBox="0 0 1024 765" preserveAspectRatio="xMidYMid meet" role="group" aria-label="Peta interaktif ruang laboratorium lantai 8">
                    @foreach($floorplanZones as $zone)
                        @php
                            $zRoom = $roomsByIdMap->get($zone['id']);
                            $zLabel = $zRoom ? $zRoom->labelWithCapacity() : $zone['id'];
                        @endphp
                        @if($zRoom)
                            <g class="floorplan-room-zone status-free"
                               data-floorplan-room="{{ $zone['id'] }}"
                               role="button"
                               tabindex="0"
                               aria-label="Ruang {{ $zLabel }}. Klik untuk menyoroti kolom jadwalnya.">
                                <rect x="{{ $zone['x'] }}" y="{{ $zone['y'] }}" width="{{ $zone['w'] }}" height="{{ $zone['h'] }}" rx="3" class="floorplan-room-rect"></rect>
                                <title>{{ $zLabel }}</title>
                            </g>
                        @endif
                    @endforeach
                </svg>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4 shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="schedulePeriodFilter">1. Periode</label>
                <select name="period_id" id="schedulePeriodFilter" class="form-select">
                    @foreach($allPeriods as $p)
                        <option value="{{ $p->id }}" @selected($period && $period->id == $p->id)>
                            {{ $p->name }} @if($p->is_active) (Aktif) @endif
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold" for="scheduleWeekFilter">2. Minggu Pertemuan / Kalender</label>
                <select name="week" id="scheduleWeekFilter" class="form-select">
                    @foreach($calendar as $w)
                        <option value="{{ $w['week_index'] }}" @selected($weekIndex == $w['week_index'])>{{ $w['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold" for="scheduleDayFilter">3. Hari</label>
                <select name="day" id="scheduleDayFilter" class="form-select">
                    @foreach(['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $index => $dayName)
                        <option value="{{ $index + 1 }}" @selected($day == $index + 1)>{{ $dayName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold" for="scheduleRoomFilter">4. Laboratorium</label>
                <select name="room_id" id="scheduleRoomFilter" class="form-select">
                    <option value="">Semua Lab ({{ $allRooms->count() }} Ruangan)</option>
                    @foreach($allRooms as $r)
                        <option value="{{ $r->id }}" @selected($selectedRoomId == $r->id)>{{ $r->labelWithCapacity() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="button" id="btnResetScheduleFilter" class="btn btn-outline-secondary w-100 d-none" title="Reset ke hari/minggu aktif">Reset</button>
            </div>
        </div>
    </div>
</div>

<svg xmlns="http://www.w3.org/2000/svg" class="d-none" aria-hidden="true">
    <symbol id="icon-pencil-square" viewBox="0 0 16 16">
        <path d="M15.502 1.94a.5.5 0 0 1 0 .706L14.459 3.69l-2-2L13.502.646a.5.5 0 0 1 .707 0l1.293 1.293zm-1.75 2.456-2-2L4.939 9.21a.5.5 0 0 0-.121.196l-.805 2.414a.25.25 0 0 0 .316.316l2.414-.805a.5.5 0 0 0 .196-.12l6.813-6.814z"/>
        <path fill-rule="evenodd" d="M1 13.5A1.5 1.5 0 0 0 2.5 15h11a1.5 1.5 0 0 0 1.5-1.5v-6a.5.5 0 0 0-1 0v6a.5.5 0 0 1-.5.5h-11a.5.5 0 0 1-.5-.5v-11a.5.5 0 0 1 .5-.5H9a.5.5 0 0 0 0-1H2.5A1.5 1.5 0 0 0 1 2.5v11z"/>
    </symbol>
</svg>

<div class="card shadow-sm border mb-5 schedule-table-card" id="scheduleTableCard">
    <div class="card-header bg-white py-3 px-3 px-md-4 border-bottom">
        <h2 class="h5 mb-0 fw-bold">Jadwal Penggunaan Laboratorium</h2>
    </div>
    <div class="schedule-sticky-legend bg-white border-bottom px-3 px-md-4 py-2" id="scheduleStickyLegend">
        <div class="d-flex flex-wrap align-items-center gap-3 small">
            <span class="fw-bold">Keterangan:</span>
            @foreach($studyPrograms as $sp)
                <span class="d-inline-flex align-items-center gap-1">
                    <span class="d-inline-block border" style="width: 16px; height: 16px; background-color: {{ $sp->color_hex }};"></span>
                    <span>{{ $sp->name }}</span>
                </span>
            @endforeach
            <span class="d-inline-flex align-items-center gap-1">
                <span class="d-inline-block border" style="width: 16px; height: 16px; background-color: #BFE3F7;"></span>
                <span>Peminjaman Disetujui</span>
            </span>
            <span class="d-inline-flex align-items-center gap-1">
                <span class="d-inline-block legend-pending-swatch"></span>
                <span>Pending Peminjaman (Tetap Bisa Dipinjam)</span>
            </span>
            @if($canSeeInactiveSessions)
                <span class="d-inline-flex align-items-center gap-1">
                    <span class="d-inline-block border" style="width: 16px; height: 16px; background-color: #f8f9fa; border: 1px dashed #adb5bd !important;"></span>
                    <span>Kuliah Libur / Nonaktif</span>
                </span>
            @endif
            <span class="d-inline-flex align-items-center gap-1">
                <span class="d-inline-block border bg-white" style="width: 16px; height: 16px;"></span>
                <span>Kosong (Dapat Dipinjam)</span>
            </span>
        </div>
    </div>
    <div class="card-body p-2 p-md-3 bg-light bg-opacity-25" id="scheduleTableWrapper">
        <div id="scheduleGridViewWrap">
        <table id="scheduleGridTable" class="table table-bordered align-middle text-center schedule-grid-table">
            <thead class="table-light" id="scheduleGridThead">
                <tr>
                    <th class="col-jam fw-bold text-secondary text-center" style="font-size: 0.78rem;">Jam</th>
                    @foreach($rooms as $room)
                        <th class="col-room fw-bold text-dark text-center" data-room-col="{{ $room->id }}" style="font-size: 0.78rem;">{{ $room->labelWithCapacity() }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody id="scheduleGridTbody">
                @php
                    $csrfField = csrf_field();
                    if ($isInternal) {
                        $unbookableSlotTitle = 'Tidak dapat dipinjam (waktu telah lewat)';
                    } else {
                        $unbookableSlotTitle = 'Tidak dapat dipinjam (minimal pengajuan H-2)';
                    }
                    $renderSessionControls = function (array $sess, string $wrapperCls) use ($csrfField): string {
                        if (empty($sess['can_manage'])) return '';
                        if (!empty($sess['is_active'])) {
                            $checked = 'checked';
                            $tip = 'Klik untuk meliburkan';
                        } else {
                            $checked = '';
                            $tip = 'Klik untuk mengaktifkan kembali';
                        }
                        $sId = (int) $sess['schedule_id'];
                        $wNo = (int) $sess['week_no'];
                        $url = e($sess['toggle_url']);
                        return '<div class="' . $wrapperCls . ' d-flex justify-content-center align-items-center gap-2">'
                            . '<form method="POST" action="' . $url . '" class="d-inline-block m-0 session-toggle-form" data-schedule-id="' . $sId . '" data-week-no="' . $wNo . '">'
                            . $csrfField
                            . '<div class="form-check form-switch m-0 p-0" title="' . $tip . '">'
                            . '<input class="form-check-input m-0 session-toggle-input" type="checkbox" role="switch" id="toggle-' . $sId . '-' . $wNo . '" ' . $checked . '>'
                            . '</div></form>'
                            . '<button type="button" class="btn btn-sm btn-light border py-0 px-1 text-secondary" style="font-size: 0.68rem; line-height: 1.2;" title="Pindah Jadwal / Ruangan / Waktu" data-bs-toggle="modal" data-bs-target="#overrideSessionModal" data-schedule-id="' . $sId . '" data-week-no="' . $wNo . '">'
                            . '<svg width="11" height="11" fill="currentColor"><use href="#icon-pencil-square"/></svg></button></div>';
                    };
                @endphp
                @foreach($initialGridRows as $row)
                    <tr>
                        <td class="col-jam table-light fw-bold text-secondary py-2" style="font-size: 0.78rem; white-space: nowrap;">{{ $row['label'] }}</td>
                        @foreach($row['cells'] as $cell)
                            @if(!$cell['render'])
                                <td class="d-none spanned-cell"></td>
                            @elseif($cell['type'] === 'active_session')
                                @php $s = $cell['item']; @endphp
                                <td rowspan="{{ $cell['rowspan'] }}" class="col-room p-2 text-center" style="background-color: {{ $s['color_hex'] }}; vertical-align: middle;">
                                    <div class="fw-bold" style="font-size: 0.82rem; line-height: 1.25;">{{ $s['course_name'] }}</div>
                                    <div class="small text-secondary mt-1" style="font-size: 0.70rem;">
                                        {{ $s['start'] }} - {{ $s['end'] }}
                                        @if($s['class_code']) &middot; Kelas {{ $s['class_code'] }} @endif
                                    </div>
                                    @if($s['lecturer_name']) <div class="small text-dark mt-1" style="font-size: 0.70rem;">{{ $s['lecturer_name'] }}</div> @endif
                                    @if($s['note']) <div class="small text-secondary fw-semibold mt-1" style="font-size: 0.70rem;">{{ $s['note'] }}</div> @endif
                                    {!! $renderSessionControls($s, 'mt-2 pt-1 border-top border-dark border-opacity-10') !!}
                                </td>
                            @elseif($cell['type'] === 'booking')
                                @php $bk = $cell['item']; $inact = $cell['inactive']; @endphp
                                <td rowspan="{{ $cell['rowspan'] }}" class="col-room p-2 text-center" style="background-color: #BFE3F7; vertical-align: middle;">
                                    <div class="fw-bold text-dark" style="font-size: 0.82rem;">{{ $bk['display_requester'] }}</div>
                                    <div class="small text-secondary" style="font-size: 0.70rem;">{{ $bk['start'] }} - {{ $bk['end'] }}</div>
                                    @if($inact)
                                        <div class="mt-1 pt-1 border-top border-primary border-opacity-25">
                                            <div class="small text-muted" style="font-size: 0.65rem;">{{ $inact['course_name'] }}</div>
                                            <div class="small text-danger fw-semibold" style="font-size: 0.65rem;">Diliburkan</div>
                                            {!! $renderSessionControls($inact, 'mt-1') !!}
                                        </div>
                                    @endif
                                </td>
                            @elseif($cell['type'] === 'pending_slot')
                                @php
                                    $pCount = (int) ($cell['item']['count'] ?? 1);
                                    $inact = $cell['inactive'];
                                    $pendingClasses = 'col-room pending-slot px-1 py-1 text-center';
                                    if ($cell['bookable']) {
                                        $pendingClasses .= ' empty-slot';
                                    } else {
                                        $pendingClasses .= ' unbookable-slot';
                                    }
                                    if (!empty($cell['has_pending_next'])) {
                                        $pendingClasses .= ' pending-has-next';
                                    }
                                    if (empty($cell['is_pending_start'])) {
                                        $pendingClasses .= ' pending-cont';
                                    }
                                    $pendingTitle = $cell['bookable']
                                        ? "{$pCount} Pending Peminjaman di {$cell['room_label']}. Tetap dapat diklik atau digeser untuk mengajukan (masuk antrean berikutnya)."
                                        : "{$pCount} Pending Peminjaman ({$unbookableSlotTitle})";
                                @endphp
                                <td class="{{ $pendingClasses }}"
                                    data-bookable="{{ $cell['bookable'] ? '1' : '0' }}"
                                    data-room-id="{{ $cell['room_id'] }}"
                                    data-date="{{ $cell['date'] }}"
                                    data-slot-idx="{{ $row['slot_idx'] }}"
                                    data-pending-count="{{ $pCount }}"
                                    title="{{ $pendingTitle }}">
                                    @if(!empty($cell['is_pending_start']))
                                        <div class="pending-slot-label">{{ $pCount }} Pending Peminjaman</div>
                                        @if($inact)
                                            <div class="small text-danger fw-semibold" style="font-size: 0.64rem;">{{ $inact['course_name'] }} (Diliburkan)</div>
                                            {!! $renderSessionControls($inact, 'mt-1') !!}
                                        @endif
                                    @endif
                                </td>
                            @elseif($cell['type'] === 'inactive_session')
                                @php $s = $cell['item']; @endphp
                                <td rowspan="{{ $cell['rowspan'] }}" class="col-room p-2 text-center" style="background-color: #f8f9fa; border: 1px dashed #adb5bd; vertical-align: middle;">
                                    <div class="fw-semibold text-secondary" style="font-size: 0.82rem; line-height: 1.25;">{{ $s['course_name'] }}</div>
                                    <div class="small text-muted mt-1" style="font-size: 0.70rem;">
                                        {{ $s['start'] }} - {{ $s['end'] }}
                                        @if($s['class_code']) &middot; Kelas {{ $s['class_code'] }} @endif
                                    </div>
                                    @if($s['lecturer_name']) <div class="small text-muted mt-1" style="font-size: 0.70rem;">{{ $s['lecturer_name'] }}</div> @endif
                                    <div class="small text-danger fw-semibold mt-1" style="font-size: 0.70rem;">
                                        @if(!empty($s['note']))
                                            {{ $s['note'] }}
                                        @else
                                            Kuliah diliburkan.
                                        @endif
                                    </div>
                                    {!! $renderSessionControls($s, 'mt-2 pt-1 border-top border-secondary border-opacity-25') !!}
                                </td>
                            @elseif($cell['bookable'])
                                <td class="col-room empty-slot bg-white p-0"
                                    data-bookable="1"
                                    data-room-id="{{ $cell['room_id'] }}"
                                    data-date="{{ $cell['date'] }}"
                                    data-slot-idx="{{ $row['slot_idx'] }}"
                                    title="Klik atau geser untuk memblok waktu peminjaman di {{ $cell['room_label'] }}"></td>
                            @else
                                <td class="col-room unbookable-slot p-0" data-bookable="0" title="{{ $unbookableSlotTitle }}"></td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
        <div id="scheduleAgendaContainer" class="schedule-agenda-container d-none" aria-label="Daftar agenda harian per laboratorium"></div>
    </div>
</div>

<div id="bookingDragPopup" class="booking-selection-popup shadow-lg border">
    <div class="d-flex justify-content-between align-items-center px-3 py-2 bg-primary text-white rounded-top">
        <div class="d-flex align-items-center gap-2">
            <span class="fw-bold small">Peminjaman Ruangan Terpilih</span>
            <span class="badge bg-white text-primary fw-bold d-none" id="popupTotalBadge" style="font-size: 0.68rem;">1</span>
        </div>
        <button type="button" class="btn-close btn-close-white btn-sm" id="btnCancelDragSelection" aria-label="Tutup"></button>
    </div>
    <div class="p-3">
        <div id="popupFrozenContainer" class="mb-2 d-none">
            <div class="text-secondary fw-semibold mb-1" style="font-size: 0.68rem; letter-spacing: 0.03em;">RUANGAN TERKUNCI</div>
            <div id="popupFrozenList" class="d-flex flex-column gap-1" style="max-height: 120px; overflow-y: auto;"></div>
            <hr class="my-2">
        </div>
        <div id="popupActiveSelection">
            <div class="mb-2">
                <div class="text-secondary small" style="font-size: 0.70rem;">HARI & TANGGAL</div>
                <div class="fw-bold text-dark" id="popupDragDate">-</div>
            </div>
            <div class="mb-2">
                <div class="text-secondary small" style="font-size: 0.70rem;">LABORATORIUM</div>
                <div class="fw-bold text-dark" id="popupDragRoom">-</div>
            </div>
            <div class="p-2 rounded bg-light border d-flex align-items-center justify-content-between mb-2">
                <div>
                    <div class="text-secondary small" style="font-size: 0.68rem;">JAM PEMINJAMAN</div>
                    <div class="fw-bold text-primary fs-6" id="popupDragTime">-</div>
                </div>
                <span class="small fw-semibold text-primary" id="popupDragDuration">-</span>
            </div>
            <div id="popupPendingNotice" class="p-2 rounded border small mb-3 d-none" style="background-color: #fff7d6; border-color: #f59e0b !important; color: #7c2d12; font-size: 0.74rem;"></div>
        </div>
        <div id="popupWaitingNextDrag" class="p-2 rounded bg-light border text-secondary small mb-3 d-none" style="font-size: 0.76rem;">
            Jadwal sebelumnya telah dikunci. Silakan <strong>klik & geser (drag)</strong> pada kolom ruangan lain untuk menambah peminjaman berikutnya.
        </div>
        <div class="row g-2">
            <div class="col-6">
                <button type="button" id="btnFreezeAddRoom" class="btn btn-outline-primary w-100 fw-semibold py-2 shadow-sm d-flex align-items-center justify-content-center gap-1" style="font-size: 0.80rem;">
                    <span>+ Tambah Ruangan</span>
                </button>
            </div>
            <div class="col-6">
                <a href="#" id="btnConfirmDragBooking" class="btn btn-primary w-100 fw-bold py-2 shadow-sm d-flex align-items-center justify-content-center gap-1" style="font-size: 0.80rem;">
                    <span>Konfirmasi & Ajukan</span>
                </a>
            </div>
        </div>
    </div>
</div>

@if(auth()->check() && auth()->user()->hasRole('Admin', 'Kepala_Lab', 'Staf_Lab'))
<div class="modal fade" id="overrideSessionModal" tabindex="-1" aria-labelledby="overrideSessionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <div>
                    <h5 class="modal-title fw-bold fs-6" id="overrideSessionModalLabel">Override Pertemuan Kuliah</h5>
                    <div class="text-muted small" id="overrideSessionSubtitle">-</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="overrideSessionForm" method="POST" action="">
                @csrf
                @method('PATCH')
                <div class="modal-body p-4">
                    <div class="alert alert-secondary py-2 px-3 mb-3 small d-flex flex-column gap-1">
                        <div class="fw-semibold text-dark">Jadwal Induk:</div>
                        <div>Hari & Tanggal Default: <span class="fw-bold" id="overrideParentDateText">-</span></div>
                        <div>Ruangan Default: <span class="fw-bold" id="overrideParentRoomText">-</span></div>
                        <div>Waktu Default: <span class="fw-bold" id="overrideParentTimeText">-</span></div>
                    </div>
                    <div class="mb-3">
                        <label for="overrideSessionDate" class="form-label small fw-bold">Pindah ke Hari / Tanggal (Opsional)</label>
                        <input type="date" name="session_date" id="overrideSessionDate" class="form-control"
                            @if($period) min="{{ $period->start_date->toDateString() }}" max="{{ $period->end_date->toDateString() }}" @endif>
                        <div class="form-text small" style="font-size: 0.72rem;">Pilih tanggal baru jika pertemuan ini dipindahkan ke hari lain (Senin - Sabtu).</div>
                        <div class="small fw-semibold text-primary mt-1" id="overrideSessionDatePreview" style="font-size: 0.72rem;"></div>
                    </div>
                    <div class="mb-3">
                        <label for="overrideRoomId" class="form-label small fw-bold">Pindah ke Ruangan (Opsional)</label>
                        <select name="room_id" id="overrideRoomId" class="form-select">
                            <option value="">— Ikut jadwal induk —</option>
                            @foreach($allRooms as $r)
                                <option value="{{ $r->id }}">{{ $r->labelWithCapacity() }} — {{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="overrideStartTime" class="form-label small fw-bold">Jam Mulai (Opsional)</label>
                            <input type="time" name="start_time" id="overrideStartTime" class="form-control">
                        </div>
                        <div class="col-6">
                            <label for="overrideEndTime" class="form-label small fw-bold">Jam Selesai (Opsional)</label>
                            <input type="time" name="end_time" id="overrideEndTime" class="form-control">
                        </div>
                        <div class="col-12">
                            <div class="form-text small" style="font-size: 0.72rem;">Kosongkan jika jam kuliah tidak berubah. Jika diisi, jam mulai dan jam selesai wajib diisi keduanya.</div>
                        </div>
                    </div>
                    <div class="mb-1">
                        <label for="overrideNote" class="form-label small fw-bold">Catatan Override</label>
                        <input type="text" name="note" id="overrideNote" class="form-control" maxlength="100" placeholder="Contoh: Dipindah ke Lab ADV2">
                    </div>
                </div>
                <div class="modal-footer bg-light px-4 py-2 d-flex justify-content-between align-items-center">
                    <button type="submit" name="clear_override" value="1" class="btn btn-outline-danger btn-sm" id="btnResetOverride" data-confirm="Reset semua override pertemuan ini ke jadwal induk?">Reset Override</button>
                    <div class="d-flex gap-2 ms-auto">
                        <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">Simpan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@push('styles')
<style>
.floorplan-stage {
    max-width: 780px;
    width: 100%;
}
.floorplan-canvas-wrap {
    position: relative;
    width: 100%;
}
.floorplan-svg-overlay {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    display: block;
}
.floorplan-room-zone {
    cursor: pointer;
    outline: none;
}
.floorplan-room-rect {
    stroke-width: 2.5;
    transition: fill-opacity 0.15s ease, stroke-width 0.15s ease;
}
.floorplan-room-zone.status-free .floorplan-room-rect {
    fill: #16a34a;
    fill-opacity: 0.16;
    stroke: #15803d;
}
.floorplan-room-zone.status-pending .floorplan-room-rect {
    fill: #d97706;
    fill-opacity: 0.24;
    stroke: #b45309;
}
.floorplan-room-zone.status-busy .floorplan-room-rect {
    fill: #dc2626;
    fill-opacity: 0.20;
    stroke: #b91c1c;
}
.floorplan-room-zone:hover .floorplan-room-rect,
.floorplan-room-zone.is-selected .floorplan-room-rect {
    fill-opacity: 0.34;
    stroke-width: 4;
}
.floorplan-room-zone:focus-visible .floorplan-room-rect {
    stroke: #0d6efd;
    stroke-width: 5;
    fill-opacity: 0.34;
}
.floorplan-toggle-btn {
    width: 34px;
    height: 34px;
    padding: 0;
}
.floorplan-toggle-btn svg {
    transition: transform 0.18s ease;
}
.floorplan-toggle-btn.is-collapsed svg {
    transform: rotate(180deg);
}
.schedule-agenda-card.agenda-card-highlight {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2) !important;
}
.schedule-table-card {
    border-radius: 0.75rem;
    overflow: visible;
}
.schedule-sticky-legend {
    position: sticky;
    top: 0;
    z-index: 20;
}
.legend-pending-swatch {
    width: 16px;
    height: 16px;
    border: 1px dashed #b45309;
    background: repeating-linear-gradient(-45deg, #fff7d6, #fff7d6 4px, #fef0b8 4px, #fef0b8 8px);
}
.schedule-scroll-container {
    overflow: auto;
    max-height: 72vh;
    border-radius: 0.5rem;
    border: 1px solid #dee2e6;
    background: #fff;
}
.schedule-grid-table {
    table-layout: fixed !important;
    width: max-content !important;
    min-width: 100% !important;
    margin-bottom: 0 !important;
    border-collapse: separate !important;
    border-spacing: 0 !important;
}
.schedule-grid-table tr {
    height: 38px !important;
}
.schedule-grid-table th,
.schedule-grid-table td {
    border-right: 1px solid #dee2e6 !important;
    border-bottom: 1px solid #dee2e6 !important;
}
.schedule-grid-table thead th {
    position: sticky !important;
    top: 0 !important;
    z-index: 12 !important;
    background-color: #f8f9fa !important;
    box-shadow: inset 0 -2px 0 #ced4da;
    text-align: center !important;
    font-size: 0.78rem !important;
    vertical-align: middle !important;
}
.schedule-grid-table th.col-jam,
.schedule-grid-table td.col-jam {
    width: 120px !important;
    min-width: 120px !important;
    max-width: 120px !important;
    height: 38px !important;
    position: sticky !important;
    left: 0 !important;
    z-index: 10 !important;
    background-color: #f8f9fa !important;
    border-right: 2px solid #ced4da !important;
    padding: 4px 8px !important;
    vertical-align: middle !important;
}
.schedule-grid-table thead th.col-jam {
    top: 0 !important;
    left: 0 !important;
    z-index: 16 !important;
}
.schedule-grid-table th.col-room,
.schedule-grid-table td.col-room {
    width: 134px !important;
    min-width: 134px !important;
    max-width: 134px !important;
    vertical-align: middle !important;
    word-break: break-word !important;
}
.schedule-grid-table thead th.col-room-highlight {
    background-color: #dbeafe !important;
    color: #1d4ed8 !important;
    box-shadow: inset 0 -3px 0 #2563eb !important;
}
.schedule-grid-table td.empty-slot {
    cursor: pointer;
    background-color: #fff;
    user-select: none;
    transition: background-color 0.1s ease-in-out;
}
.schedule-grid-table td.empty-slot:hover {
    background-color: #e9f2ff !important;
}
.schedule-grid-table td.pending-slot {
    background: repeating-linear-gradient(-45deg, #fff7d6, #fff7d6 6px, #fef0b8 6px, #fef0b8 12px) !important;
    box-shadow: inset 3px 0 0 #b45309;
    color: #7c2d12;
}
.schedule-grid-table td.pending-slot.empty-slot:hover {
    background: #fde68a !important;
}
.schedule-grid-table td.pending-slot.pending-has-next {
    border-bottom-color: transparent !important;
}
.schedule-grid-table td.pending-slot.pending-cont {
    border-top-color: transparent !important;
}
.pending-slot-label {
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1.2;
    color: #7c2d12;
    pointer-events: none;
}
.schedule-grid-table td.empty-slot.selected-drag-slot,
.schedule-grid-table td.pending-slot.empty-slot.selected-drag-slot {
    background: #cfe2ff !important;
    outline: 2px dashed #0d6efd !important;
    outline-offset: -2px;
}
.schedule-grid-table td.empty-slot.locked-drag-slot,
.schedule-grid-table td.pending-slot.empty-slot.locked-drag-slot {
    background: #dbeafe !important;
    outline: 2px solid #2563eb !important;
    outline-offset: -2px;
    cursor: not-allowed !important;
}
.schedule-grid-table td.unbookable-slot {
    background-color: #f8f9fa !important;
    cursor: not-allowed !important;
    user-select: none;
}
.schedule-grid-table td.unbookable-slot.pending-slot {
    background: repeating-linear-gradient(-45deg, #f8f9fa, #f8f9fa 6px, #fef0b8 6px, #fef0b8 12px) !important;
}
.schedule-grid-table .form-switch {
    min-height: auto;
    padding-left: 0 !important;
    display: flex !important;
    justify-content: center !important;
    align-items: center !important;
}
.schedule-grid-table .form-switch .form-check-input {
    float: none !important;
    margin: 0 !important;
    cursor: pointer !important;
    width: 2.3em !important;
    height: 1.15em !important;
}
.booking-selection-popup {
    position: fixed;
    top: 75px;
    left: 20px;
    z-index: 1060;
    width: 356px;
    max-width: calc(100vw - 32px);
    border-radius: 0.75rem;
    background: #fff;
    border: 2px solid #0d6efd !important;
    transform: translateY(-15px);
    opacity: 0;
    pointer-events: none;
    transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 0 12px 36px rgba(13, 110, 253, 0.2), 0 4px 12px rgba(0, 0, 0, 0.08);
}
.booking-selection-popup.show {
    transform: translateY(0);
    opacity: 1;
    pointer-events: auto;
}
.schedule-agenda-card {
    border: 1px solid #dee2e6;
    border-radius: 0.6rem;
    background: #fff;
}
.schedule-agenda-item {
    border-left: 4px solid #cbd5e1;
    border-radius: 0.375rem;
    padding: 0.6rem 0.75rem;
    background-color: #f8fafc;
}
.schedule-agenda-item-approved {
    border-left-color: #0284c7;
    background-color: #e0f2fe;
}
.schedule-agenda-item-pending {
    border-left-color: #b45309;
    background-color: #fff7d6;
    color: #7c2d12;
}
.schedule-agenda-cta {
    min-height: 44px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.schedule-scroll-container::-webkit-scrollbar {
    height: 8px;
    width: 8px;
}
.schedule-scroll-container::-webkit-scrollbar-track {
    background: #f1f3f5;
    border-radius: 4px;
}
.schedule-scroll-container::-webkit-scrollbar-thumb {
    background: #ced4da;
    border-radius: 4px;
}
@media (max-width: 767.98px) {
    .schedule-sticky-legend {
        position: static;
    }
    .booking-selection-popup {
        left: 12px;
        right: 12px;
        width: auto;
        top: auto;
        bottom: 12px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .floorplan-room-rect,
    .booking-selection-popup,
    .schedule-grid-table td.empty-slot {
        transition: none !important;
    }
}
</style>
@endpush

@push('scripts')
<script>
$(document).ready(function () {
    const csrfToken = $('meta[name="csrf-token"]').attr('content') || '';
    const bookingCreateBaseUrl = @json(route('bookings.create'));
    const sessionBaseUrl = @json(url('/admin/schedule-sessions'));
    const scheduleData = JSON.parse(atob(@json($scheduleFrontendPayload)));
    const schedulesMeta = scheduleData.schedules || {};
    scheduleData.sessions = (scheduleData.sessions || []).map(s => {
        const meta = schedulesMeta[s[0]] || {};
        return {
            ...meta,
            schedule_id: s[0],
            week_no: s[1],
            date: s[2],
            is_active: Boolean(s[3]),
            room_id: s[4],
            start: s[5],
            end: s[6],
            default_date: s[7] || s[2],
            override_room: s[8] || '',
            override_start: s[9] || '',
            override_end: s[10] || '',
            note: s[11] || '',
            toggle_url: `${sessionBaseUrl}/${s[0]}/${s[1]}/toggle`,
            update_url: `${sessionBaseUrl}/${s[0]}/${s[1]}`,
        };
    });
    const roomMap = Object.fromEntries((scheduleData.rooms || []).map(r => [r.id, r]));
    const STORAGE_KEY = 'lab_frozen_drag_slots_v1';
    const FLOORPLAN_COLLAPSE_KEY = 'lab_floorplan_collapsed_v1';
    const isAuthenticated = @json(auth()->check());
    const canSubmitBooking = @json(auth()->check() && (auth()->user()->isInternal() || (auth()->user()->status === 'active' && auth()->user()->is_active)));
    const loginUrl = @json(route('login'));

    let renderedRoomSig = @json($rooms->pluck('id')->join(','));
    let isDragging = false;
    let dragRoomId = null;
    let dragDateVal = null;
    let dragStartIdx = null;
    let dragCurrentIdx = null;
    let currentSelection = null;
    let lockedSelections = [];
    let lastUnbookableNoticeAt = 0;

    try {
        const parsed = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]');
        if (Array.isArray(parsed)) lockedSelections = parsed;
    } catch (e) {}

    function escapeHtml(str) {
        return window.escapeHtml(str ?? '');
    }

    function formatIndonesianDate(dateStr, padDay = false) {
        return window.formatIndonesianDate(dateStr, padDay);
    }

    function initScheduleDataTable() {
        window.initAppDataTable('#scheduleGridTable', {
            paging: false,
            ordering: false,
            info: false,
            searching: false,
            autoWidth: false,
            dom: "<'schedule-scroll-container shadow-sm'tr>"
        });
    }

    function renderManageControls(sess, wrapperClass) {
        if (!sess.can_manage) return '';
        let checkedAttr = '';
        let tip = 'Klik untuk mengaktifkan kembali';
        if (sess.is_active) {
            checkedAttr = 'checked';
            tip = 'Klik untuk meliburkan';
        }
        return `<div class="${wrapperClass} d-flex justify-content-center align-items-center gap-2">
            <form method="POST" action="${escapeHtml(sess.toggle_url)}" class="d-inline-block m-0 session-toggle-form" data-schedule-id="${sess.schedule_id}" data-week-no="${sess.week_no}">
                <input type="hidden" name="_token" value="${escapeHtml(csrfToken)}">
                <div class="form-check form-switch m-0 p-0" title="${tip}">
                    <input class="form-check-input m-0 session-toggle-input" type="checkbox" role="switch" id="toggle-${sess.schedule_id}-${sess.week_no}" ${checkedAttr}>
                </div>
            </form>
            <button type="button" class="btn btn-sm btn-light border py-0 px-1 text-secondary" style="font-size: 0.68rem; line-height: 1.2;" title="Pindah Jadwal / Ruangan / Waktu" data-bs-toggle="modal" data-bs-target="#overrideSessionModal" data-schedule-id="${sess.schedule_id}" data-week-no="${sess.week_no}">
                <svg width="11" height="11" fill="currentColor"><use href="#icon-pencil-square"/></svg>
            </button>
        </div>`;
    }

    function saveLockedSelections() {
        try {
            if (lockedSelections.length > 0) sessionStorage.setItem(STORAGE_KEY, JSON.stringify(lockedSelections));
            else sessionStorage.removeItem(STORAGE_KEY);
        } catch (e) {}
    }

    function syncLockedGridVisuals() {
        $('.empty-slot.locked-drag-slot').removeClass('locked-drag-slot');
        lockedSelections.forEach(function (sel) {
            for (let i = sel.minIdx; i <= sel.maxIdx; i++) {
                $(`.empty-slot[data-room-id="${sel.roomId}"][data-date="${sel.date}"][data-slot-idx="${i}"]`).addClass('locked-drag-slot');
            }
        });
    }

    function buildConfirmUrl() {
        const all = [...lockedSelections];
        if (currentSelection) {
            all.push(currentSelection);
        }
        if (!all.length) return '#';
        if (all.length === 1) {
            const s = all[0];
            return `${bookingCreateBaseUrl}?room_id=${encodeURIComponent(s.roomId)}&date=${encodeURIComponent(s.date)}&start=${encodeURIComponent(s.start)}&end=${encodeURIComponent(s.end)}`;
        }
        const params = new URLSearchParams();
        all.forEach(function (s, idx) {
            params.append(`slots[${idx}][room_id]`, s.roomId);
            params.append(`slots[${idx}][date]`, s.date);
            params.append(`slots[${idx}][start]`, s.start);
            params.append(`slots[${idx}][end]`, s.end);
        });
        return `${bookingCreateBaseUrl}?${params.toString()}`;
    }

    function renderPopupState() {
        syncLockedGridVisuals();
        let totalCount = lockedSelections.length;
        if (currentSelection) {
            totalCount += 1;
        }
        if (!totalCount) {
            $('#bookingDragPopup').removeClass('show');
            return;
        }
        $('#popupTotalBadge').text(`${totalCount} Ruangan`).toggleClass('d-none', totalCount <= 1);
        if (lockedSelections.length > 0) {
            $('#popupFrozenContainer').removeClass('d-none');
            $('#popupFrozenList').html(lockedSelections.map(function (item, idx) {
                return `
                <div class="d-flex justify-content-between align-items-center px-2 py-1 rounded border bg-primary bg-opacity-10" style="font-size: 0.74rem;">
                    <div class="text-truncate me-2">
                        <span class="fw-bold text-primary">${escapeHtml(item.roomLabel)}</span>
                        <span class="text-dark">• ${escapeHtml(item.start)} - ${escapeHtml(item.end)}</span>
                        <div class="text-secondary" style="font-size: 0.66rem;">${escapeHtml(item.dateFormatted)}</div>
                    </div>
                    <button type="button" class="btn btn-sm p-0 px-1 text-danger border-0 fw-bold btn-remove-frozen" data-idx="${idx}" title="Hapus ruangan ini">&times;</button>
                </div>`;
            }).join(''));
        } else {
            $('#popupFrozenContainer').addClass('d-none');
            $('#popupFrozenList').empty();
        }

        if (currentSelection) {
            $('#popupActiveSelection').removeClass('d-none');
            $('#popupWaitingNextDrag').addClass('d-none');
            $('#popupDragDate').text(currentSelection.dateFormatted);
            $('#popupDragRoom').text(currentSelection.roomLabel);
            $('#popupDragTime').text(`${currentSelection.start} - ${currentSelection.end}`);
            $('#popupDragDuration').text(currentSelection.durationText);
            if (currentSelection.pendingCount > 0) {
                $('#popupPendingNotice')
                    .text(`Rentang ini memiliki ${currentSelection.pendingCount} pending peminjaman. Pengajuan Anda tetap dapat dikirim dan masuk antrean berikutnya.`)
                    .removeClass('d-none');
            } else {
                $('#popupPendingNotice').addClass('d-none').text('');
            }
            $('#btnFreezeAddRoom').prop('disabled', false);
        } else {
            $('#popupActiveSelection').addClass('d-none');
            $('#popupWaitingNextDrag').removeClass('d-none');
            $('#popupPendingNotice').addClass('d-none').text('');
            $('#btnFreezeAddRoom').prop('disabled', true);
        }
        $('#btnConfirmDragBooking').attr('href', buildConfirmUrl());
        $('#bookingDragPopup').addClass('show');
    }

    function clearActiveDragOnly() {
        $('.empty-slot.selected-drag-slot').removeClass('selected-drag-slot');
        isDragging = false;
        dragRoomId = dragDateVal = dragStartIdx = dragCurrentIdx = currentSelection = null;
    }

    function updateDragSelection() {
        if (!dragRoomId || dragStartIdx === null || dragCurrentIdx === null) return;
        const min = Math.min(dragStartIdx, dragCurrentIdx);
        const max = Math.max(dragStartIdx, dragCurrentIdx);
        const targetCells = [];
        let maxPendingCount = 0;
        for (let i = min; i <= max; i++) {
            const cell = document.querySelector(`.empty-slot[data-room-id="${dragRoomId}"][data-slot-idx="${i}"]`);
            if (!cell || cell.classList.contains('locked-drag-slot') || cell.dataset.bookable === '0') return;
            const pCnt = Number(cell.dataset.pendingCount || 0);
            if (pCnt > maxPendingCount) maxPendingCount = pCnt;
            targetCells.push(cell);
        }
        $('.empty-slot.selected-drag-slot').removeClass('selected-drag-slot');
        targetCells.forEach(function (c) { c.classList.add('selected-drag-slot'); });

        const slots = scheduleData.time_slots || [];
        const startTime = slots[min]?.start || '';
        const endTime = slots[max]?.end || '';
        const totalMinutes = (max - min + 1) * 30;
        const h = Math.floor(totalMinutes / 60);
        const m = totalMinutes % 60;
        const rm = roomMap[dragRoomId] || { id: dragRoomId, name: dragRoomId, label: dragRoomId };

        let durationText = `${m} Menit`;
        if (m === 0) {
            durationText = `${h} Jam`;
        } else if (h > 0) {
            durationText = `${h} Jam ${m} Mnt`;
        }

        currentSelection = {
            roomId: dragRoomId,
            roomLabel: rm.label || dragRoomId,
            date: dragDateVal,
            dateFormatted: formatIndonesianDate(dragDateVal, true),
            start: startTime,
            end: endTime,
            minIdx: min,
            maxIdx: max,
            durationText: durationText,
            pendingCount: maxPendingCount,
        };
        renderPopupState();
    }

    function syncResetFilterButton() {
        const def = scheduleData.default_state;
        const isDiff = String($('#schedulePeriodFilter').val() || '') !== String(def.period_id || '')
            || Number($('#scheduleWeekFilter').val() || 1) !== Number(def.week || 1)
            || Number($('#scheduleDayFilter').val() || 1) !== Number(def.day || 1)
            || String($('#scheduleRoomFilter').val() || '') !== '';
        $('#btnResetScheduleFilter').toggleClass('d-none', !isDiff);
    }

    function syncResponsiveScheduleView() {
        const isMobile = window.innerWidth < 768;
        $('#scheduleGridViewWrap').toggleClass('d-none', isMobile);
        $('#scheduleAgendaContainer').toggleClass('d-none', !isMobile);
    }

    function getLocalTodayAndHm() {
        const now = new Date();
        const yyyy = now.getFullYear();
        const mm = String(now.getMonth() + 1).padStart(2, '0');
        const dd = String(now.getDate()).padStart(2, '0');
        const hh = String(now.getHours()).padStart(2, '0');
        const mi = String(now.getMinutes()).padStart(2, '0');
        return { todayStr: `${yyyy}-${mm}-${dd}`, hm: `${hh}:${mi}` };
    }

    function updateFloorplanStatuses(daySessions, dayBookings, targetDateStr) {
        const { todayStr, hm } = getLocalTodayAndHm();
        const isLiveNow = Boolean(targetDateStr) && targetDateStr === todayStr && hm >= '07:00' && hm < '22:00';
        const timeSlots = scheduleData.time_slots || [];

        (scheduleData.rooms || []).forEach(function (room) {
            const rSessions = daySessions.filter(function (s) { return s.is_active && s.room_id === room.id; });
            const rApproved = dayBookings.filter(function (b) { return !b.is_pending && b.room_id === room.id; });
            const rPending = dayBookings.filter(function (b) { return b.is_pending && b.room_id === room.id; });

            let busySlots = 0;
            timeSlots.forEach(function (slot) {
                const st = slot.start;
                const used = rSessions.some(function (s) { return s.start <= st && s.end > st; })
                    || rApproved.some(function (b) { return b.start <= st && b.end > st; });
                if (used) busySlots++;
            });

            let status = 'free';
            let statusLabel = 'Tersedia';

            if (isLiveNow) {
                const curSess = rSessions.find(function (s) { return s.start <= hm && s.end > hm; });
                const curAppr = rApproved.find(function (b) { return b.start <= hm && b.end > hm; });
                const curPend = rPending.filter(function (b) { return b.start <= hm && b.end > hm; });

                if (curSess || curAppr) {
                    status = 'busy';
                    statusLabel = 'Terisi';
                } else if (curPend.length > 0) {
                    status = 'pending';
                    statusLabel = `${curPend.length} Pending`;
                }
            } else {
                if (busySlots >= 24) {
                    status = 'busy';
                    statusLabel = 'Jadwal Padat';
                } else if (rPending.length > 0) {
                    status = 'pending';
                    statusLabel = `${rPending.length} Pending Peminjaman`;
                }
            }

            const $zone = $(`.floorplan-room-zone[data-floorplan-room="${room.id}"]`);
            if ($zone.length) {
                $zone.removeClass('status-free status-pending status-busy').addClass(`status-${status}`);
                $zone.attr('aria-label', `Ruang ${room.label} (${statusLabel}). Klik untuk menyoroti kolom jadwalnya.`);
                $zone.find('title').text(`${room.label} (${statusLabel})`);
            }
        });
    }

    function focusRoomInSchedule(roomId) {
        if (!roomId) return;

        $('.floorplan-room-zone.is-selected').removeClass('is-selected');
        $(`.floorplan-room-zone[data-floorplan-room="${roomId}"]`).addClass('is-selected');

        if ($('#scheduleRoomFilter').val() && $('#scheduleRoomFilter').val() !== roomId) {
            $('#scheduleRoomFilter').val('');
            renderScheduleFrontend(true);
        }

        if (window.innerWidth < 768) {
            const card = document.querySelector(`.schedule-agenda-card[data-agenda-room="${roomId}"]`);
            if (card) {
                card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                $('.schedule-agenda-card.agenda-card-highlight').removeClass('agenda-card-highlight');
                card.classList.add('agenda-card-highlight');
                setTimeout(function () {
                    card.classList.remove('agenda-card-highlight');
                }, 2400);
            }
            return;
        }

        const tableCard = document.getElementById('scheduleTableCard');
        if (tableCard) {
            tableCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        const th = document.querySelector(`#scheduleGridThead th[data-room-col="${roomId}"]`);
        const scroller = document.querySelector('.schedule-scroll-container');
        if (th && scroller) {
            const targetLeft = Math.max(0, th.offsetLeft - 140);
            scroller.scrollTo({ left: targetLeft, behavior: 'smooth' });
            $('#scheduleGridThead th.col-room-highlight').removeClass('col-room-highlight');
            th.classList.add('col-room-highlight');
            setTimeout(function () {
                th.classList.remove('col-room-highlight');
            }, 2400);
        }
    }

    function renderAgendaView(visibleRooms, daySessions, dayBookings, targetDateStr, isSunday, minBookingDt) {
        const $container = $('#scheduleAgendaContainer');
        if (!$container.length) return;

        if (!visibleRooms.length) {
            $container.html('<div class="alert alert-light border text-center text-secondary mb-0">Tidak ada ruangan aktif yang cocok dengan filter saat ini.</div>');
            return;
        }

        const minDateOnly = String(minBookingDt || '').slice(0, 10);
        const dayHasBookableSlot = Boolean(targetDateStr) && !isSunday && (targetDateStr >= minDateOnly);

        const cardsHtml = visibleRooms.map(function (room) {
            const rSessions = daySessions
                .filter(function (s) { return s.room_id === room.id; })
                .sort(function (a, b) { return a.start.localeCompare(b.start); });
            const rApproved = dayBookings
                .filter(function (b) { return !b.is_pending && b.room_id === room.id; })
                .sort(function (a, b) { return a.start.localeCompare(b.start); });
            const rPending = dayBookings
                .filter(function (b) { return b.is_pending && b.room_id === room.id; })
                .sort(function (a, b) { return a.start.localeCompare(b.start); });

            // Gabungkan interval pending agar menampilkan "1 Pending Peminjaman", "2 Pending Peminjaman", dst.
            const pendingRuns = [];
            const slots = scheduleData.time_slots || [];
            let run = null;
            slots.forEach(function (slot) {
                const st = slot.start;
                const overlappingPending = rPending.filter(function (b) { return b.start <= st && b.end > st; });
                const blockedBySolid = rSessions.some(function (s) { return s.is_active && s.start <= st && s.end > st; })
                    || rApproved.some(function (b) { return b.start <= st && b.end > st; });

                if (!blockedBySolid && overlappingPending.length > 0) {
                    const cnt = overlappingPending.length;
                    if (run && run.count === cnt && run.end === st) {
                        run.end = slot.end;
                    } else {
                        if (run) pendingRuns.push(run);
                        run = { start: st, end: slot.end, count: cnt };
                    }
                } else if (run) {
                    pendingRuns.push(run);
                    run = null;
                }
            });
            if (run) pendingRuns.push(run);

            const timeline = [];
            rSessions.forEach(function (s) {
                timeline.push({ sortKey: s.start, kind: s.is_active ? 'active_session' : 'inactive_session', data: s });
            });
            rApproved.forEach(function (b) {
                timeline.push({ sortKey: b.start, kind: 'approved', data: b });
            });
            pendingRuns.forEach(function (p) {
                timeline.push({ sortKey: p.start, kind: 'pending', data: p });
            });
            timeline.sort(function (a, b) { return a.sortKey.localeCompare(b.sortKey); });

            let itemsHtml = '';
            if (!timeline.length) {
                itemsHtml = '<div class="small text-secondary py-2">Belum ada jadwal kuliah maupun peminjaman pada tanggal ini. Seluruh jam operasional (07:00 - 22:00) tersedia.</div>';
            } else {
                itemsHtml = '<div class="d-flex flex-column gap-2">' + timeline.map(function (entry) {
                    if (entry.kind === 'active_session') {
                        const s = entry.data;
                        const clsText = s.class_code ? ` (Kelas ${escapeHtml(s.class_code)})` : '';
                        const lect = s.lecturer_name ? `<div class="small text-secondary">${escapeHtml(s.lecturer_name)}</div>` : '';
                        return `<div class="schedule-agenda-item" style="border-left-color: #475569; background-color: ${escapeHtml(s.color_hex)};">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="fw-bold small text-dark">${escapeHtml(s.course_name)}${clsText}</div>
                                <span class="small fw-semibold text-dark text-nowrap">${escapeHtml(s.start)} - ${escapeHtml(s.end)}</span>
                            </div>
                            ${lect}
                        </div>`;
                    }
                    if (entry.kind === 'inactive_session') {
                        const s = entry.data;
                        return `<div class="schedule-agenda-item" style="border-left-color: #94a3b8; background-color: #f8f9fa;">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="fw-semibold small text-secondary">${escapeHtml(s.course_name)} <span class="text-danger">(Diliburkan)</span></div>
                                <span class="small text-secondary text-nowrap">${escapeHtml(s.start)} - ${escapeHtml(s.end)}</span>
                            </div>
                        </div>`;
                    }
                    if (entry.kind === 'approved') {
                        const b = entry.data;
                        return `<div class="schedule-agenda-item schedule-agenda-item-approved">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="fw-bold small text-dark">${escapeHtml(b.display_requester)}</div>
                                <span class="small fw-semibold text-dark text-nowrap">${escapeHtml(b.start)} - ${escapeHtml(b.end)}</span>
                            </div>
                            <div class="small text-secondary">Peminjaman Disetujui</div>
                        </div>`;
                    }
                    const p = entry.data;
                    return `<div class="schedule-agenda-item schedule-agenda-item-pending">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div class="fw-bold small">${p.count} Pending Peminjaman</div>
                            <span class="small fw-semibold text-nowrap">${escapeHtml(p.start)} - ${escapeHtml(p.end)}</span>
                        </div>
                        <div class="small">Menunggu persetujuan (tetap dapat diajukan untuk antrean berikutnya).</div>
                    </div>`;
                }).join('') + '</div>';
            }

            const activeCount = rSessions.filter(function (s) { return s.is_active; }).length + rApproved.length;
            let summaryText = '<span class="small text-success fw-semibold">Kosong</span>';
            if (rPending.length > 0) {
                summaryText = `<span class="small fw-semibold" style="color: #9a3412;">${rPending.length} Pending</span>`;
            } else if (activeCount > 0) {
                summaryText = `<span class="small text-secondary">${activeCount} Kegiatan</span>`;
            }

            let actionHtml = '';
            if (dayHasBookableSlot) {
                if (isAuthenticated && canSubmitBooking) {
                    const bookHref = `${bookingCreateBaseUrl}?room_id=${encodeURIComponent(room.id)}&date=${encodeURIComponent(targetDateStr)}`;
                    actionHtml = `<a href="${bookHref}" class="btn btn-sm btn-outline-primary w-100 fw-semibold schedule-agenda-cta">Ajukan Peminjaman di ${escapeHtml(room.id)}</a>`;
                } else if (!isAuthenticated) {
                    actionHtml = `<a href="${loginUrl}" class="btn btn-sm btn-outline-secondary w-100 schedule-agenda-cta">Masuk untuk Meminjam</a>`;
                }
            } else {
                const reason = scheduleData.is_internal
                    ? 'Waktu pada tanggal ini sudah terlewat.'
                    : 'Tidak dapat dipinjam pada tanggal ini (minimal H-2 / Minggu tutup).';
                actionHtml = `<div class="small text-secondary">${reason}</div>`;
            }

            return `<div class="schedule-agenda-card p-3 mb-3 shadow-sm" data-agenda-room="${escapeHtml(room.id)}">
                <div class="d-flex justify-content-between align-items-center gap-2 pb-2 mb-2 border-bottom">
                    <div class="fw-bold text-dark">${escapeHtml(room.label)}</div>
                    ${summaryText}
                </div>
                ${itemsHtml}
                ${actionHtml ? `<div class="mt-3 pt-2 border-top">${actionHtml}</div>` : ''}
            </div>`;
        }).join('');

        $container.html(cardsHtml);
    }

    function renderScheduleFrontend(updateHistory = true) {
        const selPeriodId = String($('#schedulePeriodFilter').val() || '');
        const periodObj = scheduleData.periods.find(function (p) { return String(p.id) === selPeriodId; }) || scheduleData.periods[0] || null;
        let calendar = [];
        if (periodObj && periodObj.calendar) {
            calendar = periodObj.calendar;
        }

        let selWeekIdx = Number($('#scheduleWeekFilter').val() || 1);
        const selectedWeek = calendar.find(function (w) { return Number(w.week_index) === selWeekIdx; }) || calendar[0] || null;
        if (selectedWeek) selWeekIdx = Number(selectedWeek.week_index);

        const selDay = Math.max(1, Math.min(6, Number($('#scheduleDayFilter').val() || 1)));
        const selRoomId = String($('#scheduleRoomFilter').val() || '');

        let dayInfo = null;
        if (selectedWeek) {
            if (selDay === 6) {
                dayInfo = selectedWeek.saturday;
            } else {
                dayInfo = selectedWeek.days[selDay - 1] || null;
            }
        }
        let targetDateStr = '';
        if (dayInfo) {
            targetDateStr = dayInfo.date;
        }

        if (periodObj) {
            $('#overrideSessionDate').attr({ min: periodObj.start_date, max: periodObj.end_date });
            $('#headerPeriodName').text(periodObj.name);
            $('#headerPeriodWrapper').removeClass('d-none');
        } else {
            $('#headerPeriodWrapper').addClass('d-none');
        }

        const formattedHeaderDate = formatIndonesianDate(targetDateStr, true);
        if (formattedHeaderDate) $('#headerScheduleDate').text(formattedHeaderDate);

        if (dayInfo && dayInfo.is_holiday) {
            $('#headerHolidayBadge').text(`Libur: ${dayInfo.holiday_note || 'Hari Libur'}`).removeClass('d-none');
        } else {
            $('#headerHolidayBadge').addClass('d-none');
        }

        if (currentSelection && (currentSelection.date !== targetDateStr || (selRoomId && currentSelection.roomId !== selRoomId))) {
            clearActiveDragOnly();
        }

        let visibleRooms = scheduleData.rooms;
        if (selRoomId) {
            visibleRooms = scheduleData.rooms.filter(function (r) { return r.id === selRoomId; });
        }

        let daySessions = [];
        if (periodObj && targetDateStr) {
            daySessions = scheduleData.sessions.filter(function (s) {
                return Number(s.period_id) === Number(periodObj.id)
                    && s.date === targetDateStr
                    && (scheduleData.can_see_inactive || s.is_active);
            });
        }

        let dayBookings = [];
        if (targetDateStr) {
            dayBookings = scheduleData.bookings.filter(function (b) {
                return b.date === targetDateStr;
            });
        }

        const timeSlots = scheduleData.time_slots || [];
        const totalSlots = timeSlots.length;
        const gridOccupants = {};
        const cellMeta = {};

        visibleRooms.forEach(function (room) {
            gridOccupants[room.id] = timeSlots.map(function (slot) {
                const st = slot.start;
                const activeSess = daySessions.find(function (s) { return s.is_active && s.room_id === room.id && s.start <= st && s.end > st; });
                const inactiveSess = daySessions.find(function (s) { return !s.is_active && s.room_id === room.id && s.start <= st && s.end > st; });
                const approvedBk = dayBookings.find(function (b) { return !b.is_pending && b.room_id === room.id && b.start <= st && b.end > st; });
                const pendingItems = dayBookings.filter(function (b) { return b.is_pending && b.room_id === room.id && b.start <= st && b.end > st; });

                if (activeSess) return { type: 'active_session', key: `sess_${activeSess.schedule_id}_${activeSess.week_no}`, item: activeSess, inactive: null };
                if (approvedBk) return { type: 'booking', key: approvedBk.key, item: approvedBk, inactive: inactiveSess || null };
                if (pendingItems.length > 0) {
                    const pKeys = pendingItems.map(function (p) { return String(p.key); }).sort().join('|');
                    return {
                        type: 'pending_slot',
                        key: `pend_${pendingItems.length}_${pKeys}`,
                        item: { count: pendingItems.length, items: pendingItems },
                        inactive: inactiveSess || null,
                    };
                }
                if (inactiveSess) return { type: 'inactive_session', key: `inactive_${inactiveSess.schedule_id}_${inactiveSess.week_no}`, item: inactiveSess, inactive: null };
                return { type: 'empty', key: null, item: null, inactive: null };
            });

            cellMeta[room.id] = [];
            let idx = 0;
            while (idx < totalSlots) {
                const occ = gridOccupants[room.id][idx];
                if (occ.type === 'empty' || occ.type === 'pending_slot') {
                    const prev = idx > 0 ? gridOccupants[room.id][idx - 1] : null;
                    const next = (idx + 1) < totalSlots ? gridOccupants[room.id][idx + 1] : null;
                    const isPendingStart = occ.type === 'pending_slot' && (!prev || prev.type !== 'pending_slot' || prev.key !== occ.key);
                    const hasPendingNext = occ.type === 'pending_slot' && Boolean(next && next.type === 'pending_slot' && next.key === occ.key);
                    cellMeta[room.id][idx++] = {
                        render: true,
                        rowspan: 1,
                        data: occ,
                        is_pending_start: isPendingStart,
                        has_pending_next: hasPendingNext,
                    };
                } else {
                    let span = 1;
                    while ((idx + span) < totalSlots && gridOccupants[room.id][idx + span].key === occ.key) span++;
                    cellMeta[room.id][idx] = { render: true, rowspan: span, data: occ, is_pending_start: false, has_pending_next: false };
                    for (let s = 1; s < span; s++) cellMeta[room.id][idx + s] = { render: false };
                    idx += span;
                }
            }
        });

        const nextRoomSig = visibleRooms.map(function (r) { return r.id; }).join(',');
        const columnsChanged = nextRoomSig !== renderedRoomSig;

        if (columnsChanged) {
            if ($.fn.DataTable.isDataTable('#scheduleGridTable')) {
                $('#scheduleGridTable').DataTable().destroy();
            }
            const headerCellsHtml = visibleRooms.map(function (r) {
                return `<th class="col-room fw-bold text-dark text-center" data-room-col="${escapeHtml(r.id)}" style="font-size: 0.78rem;">${escapeHtml(r.label)}</th>`;
            }).join('');
            $('#scheduleGridThead').html(`<tr><th class="col-jam fw-bold text-secondary text-center" style="font-size: 0.78rem;">Jam</th>${headerCellsHtml}</tr>`);
        }

        let isSunday = false;
        if (targetDateStr) {
            isSunday = new Date(targetDateStr + 'T00:00:00').getDay() === 0;
        }
        const minBookingDt = scheduleData.min_booking_datetime || '';

        const rowsHtml = timeSlots.map(function (slot, slotIdx) {
            const isBookable = Boolean(targetDateStr) && !isSunday && (`${targetDateStr} ${slot.start}` >= minBookingDt);
            const bookableFlag = isBookable ? 1 : 0;

            const cellsHtml = visibleRooms.map(function (room) {
                const meta = cellMeta[room.id][slotIdx];
                if (!meta || !meta.render) return `<td class="d-none spanned-cell"></td>`;
                const occ = meta.data;

                if (occ.type === 'active_session') {
                    const s = occ.item;
                    let classCodeHtml = '';
                    if (s.class_code) {
                        classCodeHtml = ` &middot; Kelas ${escapeHtml(s.class_code)}`;
                    }
                    let lecturerHtml = '';
                    if (s.lecturer_name) {
                        lecturerHtml = `<div class="small text-dark mt-1" style="font-size: 0.70rem;">${escapeHtml(s.lecturer_name)}</div>`;
                    }
                    let noteHtml = '';
                    if (s.note) {
                        noteHtml = `<div class="small text-secondary fw-semibold mt-1" style="font-size: 0.70rem;">${escapeHtml(s.note)}</div>`;
                    }
                    return `<td rowspan="${meta.rowspan}" class="col-room p-2 text-center" style="background-color: ${escapeHtml(s.color_hex)}; vertical-align: middle;">
                        <div class="fw-bold" style="font-size: 0.82rem; line-height: 1.25;">${escapeHtml(s.course_name)}</div>
                        <div class="small text-secondary mt-1" style="font-size: 0.70rem;">${escapeHtml(s.start)} - ${escapeHtml(s.end)}${classCodeHtml}</div>
                        ${lecturerHtml}
                        ${noteHtml}
                        ${renderManageControls(s, 'mt-2 pt-1 border-top border-dark border-opacity-10')}
                    </td>`;
                }

                if (occ.type === 'booking') {
                    const bk = occ.item;
                    const inact = occ.inactive;
                    const mainHtml = `<div class="fw-bold text-dark" style="font-size: 0.82rem;">${escapeHtml(bk.display_requester)}</div><div class="small text-secondary" style="font-size: 0.70rem;">${escapeHtml(bk.start)} - ${escapeHtml(bk.end)}</div>`;

                    let inactHtml = '';
                    if (inact) {
                        inactHtml = `<div class="mt-1 pt-1 border-top border-primary border-opacity-25">
                            <div class="small text-muted" style="font-size: 0.65rem;">${escapeHtml(inact.course_name)}</div>
                            <div class="small text-danger fw-semibold" style="font-size: 0.65rem;">Diliburkan</div>
                            ${renderManageControls(inact, 'mt-1')}
                        </div>`;
                    }
                    return `<td rowspan="${meta.rowspan}" class="col-room p-2 text-center" style="background-color: #BFE3F7; vertical-align: middle;">${mainHtml}${inactHtml}</td>`;
                }

                if (occ.type === 'pending_slot') {
                    const pCount = Number(occ.item.count || 1);
                    const inact = occ.inactive;
                    let cls = 'col-room pending-slot px-1 py-1 text-center';
                    cls += isBookable ? ' empty-slot' : ' unbookable-slot';
                    if (meta.has_pending_next) cls += ' pending-has-next';
                    if (!meta.is_pending_start) cls += ' pending-cont';

                    let unbookableTip = 'Tidak dapat dipinjam (minimal pengajuan H-2)';
                    if (scheduleData.is_internal) {
                        unbookableTip = 'Tidak dapat dipinjam (waktu telah lewat)';
                    }
                    const tip = isBookable
                        ? `${pCount} Pending Peminjaman di ${room.label}. Tetap dapat diklik atau digeser untuk mengajukan (masuk antrean berikutnya).`
                        : `${pCount} Pending Peminjaman (${unbookableTip})`;

                    let innerHtml = '';
                    if (meta.is_pending_start) {
                        innerHtml = `<div class="pending-slot-label">${pCount} Pending Peminjaman</div>`;
                        if (inact) {
                            innerHtml += `<div class="small text-danger fw-semibold" style="font-size: 0.64rem;">${escapeHtml(inact.course_name)} (Diliburkan)</div>${renderManageControls(inact, 'mt-1')}`;
                        }
                    }

                    return `<td class="${cls}" data-bookable="${bookableFlag}" data-room-id="${escapeHtml(room.id)}" data-date="${escapeHtml(targetDateStr)}" data-slot-idx="${slotIdx}" data-pending-count="${pCount}" title="${escapeHtml(tip)}">${innerHtml}</td>`;
                }

                if (occ.type === 'inactive_session') {
                    const s = occ.item;
                    let classCodeHtml = '';
                    if (s.class_code) {
                        classCodeHtml = ` &middot; Kelas ${escapeHtml(s.class_code)}`;
                    }
                    let lecturerHtml = '';
                    if (s.lecturer_name) {
                        lecturerHtml = `<div class="small text-muted mt-1" style="font-size: 0.70rem;">${escapeHtml(s.lecturer_name)}</div>`;
                    }
                    return `<td rowspan="${meta.rowspan}" class="col-room p-2 text-center" style="background-color: #f8f9fa; border: 1px dashed #adb5bd; vertical-align: middle;">
                        <div class="fw-semibold text-secondary" style="font-size: 0.82rem; line-height: 1.25;">${escapeHtml(s.course_name)}</div>
                        <div class="small text-muted mt-1" style="font-size: 0.70rem;">${escapeHtml(s.start)} - ${escapeHtml(s.end)}${classCodeHtml}</div>
                        ${lecturerHtml}
                        <div class="small text-danger fw-semibold mt-1" style="font-size: 0.70rem;">${escapeHtml(s.note || 'Diliburkan.')}</div>
                        ${renderManageControls(s, 'mt-2 pt-1 border-top border-secondary border-opacity-25')}
                    </td>`;
                }

                if (isBookable) {
                    return `<td class="col-room empty-slot bg-white p-0" data-bookable="${bookableFlag}" data-room-id="${escapeHtml(room.id)}" data-date="${escapeHtml(targetDateStr)}" data-slot-idx="${slotIdx}" title="Klik atau geser untuk memblok waktu peminjaman di ${escapeHtml(room.label)}"></td>`;
                }

                let unbookableTip = 'Tidak dapat dipinjam (minimal pengajuan H-2)';
                if (scheduleData.is_internal) {
                    unbookableTip = 'Tidak dapat dipinjam (waktu telah lewat)';
                }
                return `<td class="col-room unbookable-slot p-0" data-bookable="0" title="${unbookableTip}"></td>`;
            }).join('');

            return `<tr><td class="col-jam table-light fw-bold text-secondary py-2" style="font-size: 0.78rem; white-space: nowrap;">${escapeHtml(slot.label)}</td>${cellsHtml}</tr>`;
        }).join('');

        $('#scheduleGridTbody').html(rowsHtml);
        if (columnsChanged) {
            initScheduleDataTable();
            renderedRoomSig = nextRoomSig;
        }

        updateFloorplanStatuses(daySessions, dayBookings, targetDateStr);
        renderAgendaView(visibleRooms, daySessions, dayBookings, targetDateStr, isSunday, minBookingDt);
        syncResetFilterButton();
        renderPopupState();

        if (updateHistory && window.history?.replaceState) {
            const url = new URL(window.location.href);
            if (periodObj) url.searchParams.set('period_id', periodObj.id);
            url.searchParams.set('week', String(selWeekIdx));
            url.searchParams.set('day', String(selDay));
            if (selRoomId) url.searchParams.set('room_id', selRoomId);
            else url.searchParams.delete('room_id');
            window.history.replaceState(null, '', url.toString());
        }
    }

    initScheduleDataTable();
    syncResponsiveScheduleView();
    window.addEventListener('resize', syncResponsiveScheduleView);

    function applyFloorplanCollapsedState(collapsed) {
        $('#floorplanCollapseBody').toggleClass('d-none', collapsed);
        $('#btnToggleFloorplan')
            .toggleClass('is-collapsed', collapsed)
            .attr('aria-expanded', String(!collapsed))
            .attr('aria-label', collapsed ? 'Tampilkan denah' : 'Sembunyikan denah')
            .attr('title', collapsed ? 'Tampilkan denah' : 'Sembunyikan denah');
    }

    try {
        if (localStorage.getItem(FLOORPLAN_COLLAPSE_KEY) === '1') {
            applyFloorplanCollapsedState(true);
        }
    } catch (e) {}

    $('#btnToggleFloorplan').on('click', function () {
        const willHide = !$('#floorplanCollapseBody').hasClass('d-none');
        applyFloorplanCollapsedState(willHide);
        try {
            localStorage.setItem(FLOORPLAN_COLLAPSE_KEY, willHide ? '1' : '0');
        } catch (e) {}
    });

    $('.floorplan-room-zone').on('click', function () {
        const roomId = this.getAttribute('data-floorplan-room');
        if (roomId) focusRoomInSchedule(roomId);
    });

    $('.floorplan-room-zone').on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            const roomId = this.getAttribute('data-floorplan-room');
            if (roomId) focusRoomInSchedule(roomId);
        }
    });

    // Sinkronkan status denah & agenda pada initial render tanpa mengubah history URL.
    renderScheduleFrontend(false);
    if (lockedSelections.length > 0) renderPopupState();

    $('#schedulePeriodFilter').on('change', function () {
        const currentVal = String($(this).val() || '');
        const periodObj = scheduleData.periods.find(function (p) { return String(p.id) === currentVal; });
        if (periodObj) {
            $('#scheduleWeekFilter').html((periodObj.calendar || []).map(function (w) {
                let selectedAttr = '';
                if (Number(w.week_index) === Number(periodObj.default_week_index)) {
                    selectedAttr = 'selected';
                }
                return `<option value="${w.week_index}" ${selectedAttr}>${escapeHtml(w.label)}</option>`;
            }).join(''));
        }
        renderScheduleFrontend(true);
    });

    $('#scheduleWeekFilter, #scheduleDayFilter, #scheduleRoomFilter').on('change', function () {
        renderScheduleFrontend(true);
    });

    $('#btnResetScheduleFilter').on('click', function () {
        const def = scheduleData.default_state;
        $('#schedulePeriodFilter').val(String(def.period_id || ''));
        const periodObj = scheduleData.periods.find(function (p) { return String(p.id) === String(def.period_id); });
        if (periodObj) {
            $('#scheduleWeekFilter').html((periodObj.calendar || []).map(function (w) {
                return `<option value="${w.week_index}">${escapeHtml(w.label)}</option>`;
            }).join(''));
        }
        $('#scheduleWeekFilter').val(String(def.week || 1));
        $('#scheduleDayFilter').val(String(def.day || 1));
        $('#scheduleRoomFilter').val('');
        renderScheduleFrontend(true);
    });

    const $wrapper = $('#scheduleTableWrapper');

    $wrapper.on('change', '.session-toggle-input', async function () {
        const toggleInput = this;
        const form = toggleInput.closest('.session-toggle-form');
        if (!form) return;

        const targetActive = toggleInput.checked;
        toggleInput.disabled = true;

        try {
            const resp = await fetch(form.action, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ is_active: targetActive }),
            });
            const json = await resp.json().catch(function () { return null; });
            if (resp.ok && json?.success) {
                let updatedIds = [Number(form.dataset.scheduleId)];
                if (Array.isArray(json.schedule_ids)) {
                    updatedIds = json.schedule_ids.map(Number);
                }
                const targetWeek = Number(json.week_no || form.dataset.weekNo);
                scheduleData.sessions.forEach(function (s) {
                    if (Number(s.week_no) === targetWeek && (updatedIds.includes(Number(s.schedule_id)) || (Array.isArray(s.combined_ids) && s.combined_ids.some(function (id) { return updatedIds.includes(Number(id)); })))) {
                        s.is_active = Boolean(json.is_active);
                        s.note = json.note || '';
                    }
                });
                renderScheduleFrontend(false);
                if (window.showAppToast && json.message) window.showAppToast(json.message, 'success');
            } else {
                toggleInput.checked = !targetActive;
                toggleInput.disabled = false;
                if (window.showAppToast) window.showAppToast(json?.message || 'Tidak dapat mengubah status sesi pertemuan.', 'danger', 6000);
            }
        } catch (err) {
            toggleInput.checked = !targetActive;
            toggleInput.disabled = false;
            if (window.showAppToast) window.showAppToast('Gagal menghubungi peladen. Silakan coba kembali.', 'danger');
        }
    });

    $wrapper.on('mousedown', function (e) {
        if (e.button !== 0) return;
        if (e.target.closest('button, input, label, form, a')) return;
        if (e.target.closest('.unbookable-slot')) {
            const nowMs = Date.now();
            if (nowMs - lastUnbookableNoticeAt > 1500 && window.showAppToast) {
                lastUnbookableNoticeAt = nowMs;
                let msg = 'Jadwal ini tidak dapat dipinjam. Pengajuan peminjaman oleh visitor wajib minimal H-2 sebelum tanggal kegiatan.';
                if (scheduleData.is_internal) {
                    msg = 'Jadwal ini tidak dapat dipinjam karena waktu kegiatan sudah terlewat.';
                }
                window.showAppToast(msg, 'warning');
            }
            return;
        }
        const slot = e.target.closest('.empty-slot');
        if (!slot || slot.classList.contains('locked-drag-slot') || slot.dataset.bookable === '0') return;
        e.preventDefault();
        isDragging = true;
        dragRoomId = slot.dataset.roomId;
        dragDateVal = slot.dataset.date;
        dragStartIdx = dragCurrentIdx = Number(slot.dataset.slotIdx);
        updateDragSelection();
    });

    $wrapper.on('mouseover', function (e) {
        if (!isDragging) return;
        const slot = e.target.closest('.empty-slot');
        if (slot && !slot.classList.contains('locked-drag-slot') && slot.dataset.bookable !== '0' && slot.dataset.roomId === dragRoomId) {
            dragCurrentIdx = Number(slot.dataset.slotIdx);
            updateDragSelection();
        }
    });

    $(document).on('mouseup', () => { isDragging = false; });

    $('#btnFreezeAddRoom').on('click', function (e) {
        e.preventDefault();
        if (!currentSelection) return;
        lockedSelections.push({ ...currentSelection });
        saveLockedSelections();
        clearActiveDragOnly();
        renderPopupState();
    });

    $('#popupFrozenList').on('click', '.btn-remove-frozen', function (e) {
        e.preventDefault();
        const idx = Number(this.dataset.idx);
        if (!isNaN(idx) && idx >= 0 && idx < lockedSelections.length) {
            lockedSelections.splice(idx, 1);
            saveLockedSelections();
            renderPopupState();
        }
    });

    $('#btnConfirmDragBooking').on('click', function (e) {
        const url = buildConfirmUrl();
        if (!url || url === '#') { e.preventDefault(); return; }
        try { sessionStorage.removeItem(STORAGE_KEY); } catch (err) {}
        this.href = url;
    });

    $('#btnCancelDragSelection').on('click', function (e) {
        e.preventDefault();
        clearActiveDragOnly();
        lockedSelections = [];
        saveLockedSelections();
        syncLockedGridVisuals();
        $('#bookingDragPopup').removeClass('show');
    });

    const overrideModalEl = document.getElementById('overrideSessionModal');
    if (overrideModalEl) {
        $('#overrideSessionDate').on('input', function () {
            let previewText = '';
            if (this.value) {
                previewText = `Hari terpilih: ${formatIndonesianDate(this.value)}`;
            }
            $('#overrideSessionDatePreview').text(previewText);
        });

        overrideModalEl.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            const schedId = Number(btn.getAttribute('data-schedule-id'));
            const weekNo = Number(btn.getAttribute('data-week-no'));
            const sess = scheduleData.sessions.find(function (s) { return Number(s.schedule_id) === schedId && Number(s.week_no) === weekNo; });
            if (!sess) return;

            let subtitleClassCode = '';
            if (sess.class_code) {
                subtitleClassCode = ` (${sess.class_code})`;
            }
            let previewDateText = '';
            if (sess.date) {
                previewDateText = `Hari terpilih: ${formatIndonesianDate(sess.date)}`;
            }

            $('#overrideSessionForm').attr('action', sess.update_url);
            $('#overrideSessionSubtitle').text(`${sess.course_name}${subtitleClassCode} • Pertemuan ke-${sess.week_no} (${formatIndonesianDate(sess.date)})`);
            $('#overrideParentDateText').text(formatIndonesianDate(sess.default_date) || '-');
            $('#overrideParentRoomText').text(sess.parent_room || '-');
            $('#overrideParentTimeText').text(`${sess.parent_start || ''} - ${sess.parent_end || ''}`);
            $('#overrideSessionDate').val(sess.date);
            if (typeof window.syncIndonesianDateInputs === 'function') {
                window.syncIndonesianDateInputs(overrideModalEl);
            }
            $('#overrideSessionDatePreview').text(previewDateText);
            $('#overrideRoomId').val(sess.override_room || '');
            $('#overrideStartTime').val(sess.override_start || '');
            $('#overrideEndTime').val(sess.override_end || '');
            $('#overrideNote').val(sess.note || '');
            const isOverridden = Boolean(sess.override_room || sess.override_start || (sess.date !== sess.default_date) || sess.note);
            $('#btnResetOverride').toggle(isOverridden);
        });
    }
});
</script>
@endpush
