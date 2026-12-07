@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-0">Master Data</h4>
        <small class="text-muted">Kelola data ruangan laboratorium, mata kuliah, dan program studi.</small>
    </div>
    <a id="btnCreateMaster" href="{{ route('master.create', $activeTab) }}" class="btn btn-primary btn-sm">
        + Tambah {{ $configs[$activeTab]['label'] }}
    </a>
</div>

<ul class="nav nav-tabs mb-4" id="masterTabs" role="tablist">
    @php
        $tabMeta = [
            'rooms' => ['label' => 'Ruangan Lab', 'count' => $rooms->count()],
            'courses' => ['label' => 'Mata Kuliah', 'count' => $courses->count()],
            'study-programs' => ['label' => 'Program Studi', 'count' => $studyPrograms->count()],
        ];
    @endphp
    @foreach ($tabMeta as $tabKey => $meta)
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold @if($activeTab === $tabKey) active @endif"
                    id="tab-{{ $tabKey }}"
                    data-bs-toggle="tab"
                    data-bs-target="#pane-{{ $tabKey }}"
                    data-tab="{{ $tabKey }}"
                    data-tab-url="{{ route('master.index', $tabKey) }}"
                    data-create-url="{{ route('master.create', $tabKey) }}"
                    data-create-label="+ Tambah {{ $configs[$tabKey]['label'] }}"
                    type="button"
                    role="tab"
                    aria-controls="pane-{{ $tabKey }}"
                    aria-selected="@if($activeTab === $tabKey) true @else false @endif">
                {{ $meta['label'] }}
                <span class="badge bg-light text-secondary border ms-1">{{ $meta['count'] }}</span>
            </button>
        </li>
    @endforeach
</ul>

<div class="tab-content" id="masterTabsContent">
    @php
        $roomsPaneClass = 'tab-pane fade';
        if ($activeTab === 'rooms') {
            $roomsPaneClass .= ' show active';
        }
        $coursesPaneClass = 'tab-pane fade';
        if ($activeTab === 'courses') {
            $coursesPaneClass .= ' show active';
        }
        $prodiPaneClass = 'tab-pane fade';
        if ($activeTab === 'study-programs') {
            $prodiPaneClass .= ' show active';
        }
    @endphp
    <div class="{{ $roomsPaneClass }}" id="pane-rooms" role="tabpanel" aria-labelledby="tab-rooms">
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="masterRoomsTable" class="table table-hover align-middle mb-0 w-100">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Nama Ruangan</th>
                                <th>Kapasitas</th>
                                <th>Status</th>
                                <th class="text-end" style="width: 140px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rooms as $room)
                                <tr>
                                    <td><span class="fw-semibold">{{ $room->id }}</span></td>
                                    <td>{{ $room->name }}</td>
                                    <td data-order="{{ (int) $room->capacity }}">{{ (int) $room->capacity }} orang</td>
                                    <td>
                                        @if($room->is_active)
                                            <span class="badge bg-success">Aktif</span>
                                        @else
                                            <span class="badge bg-secondary">Nonaktif</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @include('master._actions', [
                                            'rowType' => 'rooms',
                                            'label' => $configs['rooms']['label'],
                                            'item' => $room,
                                            'canDelete' => ((int) $room->schedules_count + (int) $room->schedule_sessions_count + (int) $room->booking_details_count) === 0,
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="{{ $coursesPaneClass }}" id="pane-courses" role="tabpanel" aria-labelledby="tab-courses">
        <div class="card shadow-sm mb-3">
            <div class="card-body py-3">
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label for="courseProdiFilter" class="form-label small fw-semibold mb-1">Program Studi</label>
                        <select id="courseProdiFilter" class="form-select form-select-sm">
                            <option value="">Semua Program Studi</option>
                            @foreach ($activeStudyPrograms as $sp)
                                <option value="{{ $sp->id }}" @if($prodiFilter === $sp->id) selected @endif>
                                    {{ $sp->id }} - {{ $sp->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="courseStatusFilter" class="form-label small fw-semibold mb-1">Status</label>
                        <select id="courseStatusFilter" class="form-select form-select-sm">
                            <option value="">Semua Status</option>
                            <option value="Aktif">Aktif</option>
                            <option value="Nonaktif">Nonaktif</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="button" id="btnResetCourseFilter" class="btn btn-outline-secondary btn-sm w-100">
                            Reset Filter
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="masterCoursesTable" class="table table-hover align-middle mb-0 w-100">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Mata Kuliah</th>
                                <th>Program Studi</th>
                                <th>Status</th>
                                <th class="text-end" style="width: 140px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($courses as $course)
                                @php
                                    if ($course->is_active) {
                                        $courseStatusText = 'Aktif';
                                    } else {
                                        $courseStatusText = 'Nonaktif';
                                    }
                                @endphp
                                <tr data-prodi="{{ $course->study_program_id }}"
                                    data-status="{{ $courseStatusText }}">
                                    <td><span class="fw-semibold">{{ $course->id }}</span></td>
                                    <td>{{ $course->name }}</td>
                                    <td>{{ $course->studyProgram?->name ?? $course->study_program_id }}</td>
                                    <td>
                                        @if($course->is_active)
                                            <span class="badge bg-success">Aktif</span>
                                        @else
                                            <span class="badge bg-secondary">Nonaktif</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @include('master._actions', [
                                            'rowType' => 'courses',
                                            'label' => $configs['courses']['label'],
                                            'item' => $course,
                                            'canDelete' => (int) $course->schedules_count === 0,
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="{{ $prodiPaneClass }}" id="pane-study-programs" role="tabpanel" aria-labelledby="tab-study-programs">
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="masterStudyProgramsTable" class="table table-hover align-middle mb-0 w-100">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Nama Program Studi</th>
                                <th>Status</th>
                                <th class="text-end" style="width: 140px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($studyPrograms as $studyProgram)
                                <tr>
                                    <td><span class="fw-semibold">{{ $studyProgram->id }}</span></td>
                                    <td>{{ $studyProgram->name }}</td>
                                    <td>
                                        @if($studyProgram->is_active)
                                            <span class="badge bg-success">Aktif</span>
                                        @else
                                            <span class="badge bg-secondary">Nonaktif</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @include('master._actions', [
                                            'rowType' => 'study-programs',
                                            'label' => $configs['study-programs']['label'],
                                            'item' => $studyProgram,
                                            'canDelete' => ((int) $studyProgram->courses_count + (int) $studyProgram->users_count) === 0,
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var roomsTable = window.initAppDataTable('#masterRoomsTable', {
        order: [[0, 'asc']],
        columnDefs: [{ orderable: false, targets: [3, 4] }]
    });

    var coursesTable = window.initAppDataTable('#masterCoursesTable', {
        order: [[0, 'asc']],
        columnDefs: [{ orderable: false, targets: [3, 4] }]
    }, function (rowNode) {
        var prodiVal = $('#courseProdiFilter').val() || '';
        var statusVal = $('#courseStatusFilter').val() || '';
        var rowProdi = rowNode.getAttribute('data-prodi') || '';
        var rowStatus = rowNode.getAttribute('data-status') || '';

        if (prodiVal && rowProdi !== prodiVal) {
            return false;
        }
        if (statusVal && rowStatus !== statusVal) {
            return false;
        }
        return true;
    });

    var studyProgramsTable = window.initAppDataTable('#masterStudyProgramsTable', {
        order: [[0, 'asc']],
        columnDefs: [{ orderable: false, targets: [2, 3] }]
    });

    if (!coursesTable) {
        return;
    }

    $('#courseProdiFilter, #courseStatusFilter').on('change', function () {
        coursesTable.draw();
    });

    $('#btnResetCourseFilter').on('click', function () {
        $('#courseProdiFilter').val('');
        $('#courseStatusFilter').val('');
        coursesTable.draw();
    });

    if ($('#courseProdiFilter').val()) {
        coursesTable.draw();
    }

    document.querySelectorAll('#masterTabs button[data-bs-toggle="tab"]').forEach(function (tabEl) {
        tabEl.addEventListener('shown.bs.tab', function (event) {
            var target = event.target;
            var createBtn = document.getElementById('btnCreateMaster');
            if (createBtn) {
                createBtn.href = target.getAttribute('data-create-url');
                createBtn.textContent = target.getAttribute('data-create-label');
            }
            var tabUrl = target.getAttribute('data-tab-url');
            if (tabUrl && window.history && window.history.replaceState) {
                window.history.replaceState(null, '', tabUrl);
            }
            if (roomsTable) roomsTable.columns.adjust();
            if (coursesTable) coursesTable.columns.adjust();
            if (studyProgramsTable) studyProgramsTable.columns.adjust();
        });
    });
});
</script>
@endpush
