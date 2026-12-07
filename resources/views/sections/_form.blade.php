@php
    $isEdit = isset($section) && $section !== null;
    $curPeriodId = null;
    $curCourseId = null;
    $curLecturerNik = null;
    $curRoomId = null;
    $curClassCode = 'A';
    $curScheduleType = '0';
    $curDayOfWeek = null;
    $curStart = null;
    $curEnd = null;

    if ($isEdit) {
        $curPeriodId = $section->period_id;
        $curCourseId = $section->course_id;
        $curLecturerNik = $section->lecturer_nik;
        $curRoomId = $section->room_id;
        $curClassCode = $section->class_code;
        $curScheduleType = $section->schedule_type;
        $curDayOfWeek = $section->day_of_week;
        $curStart = substr($section->start_time, 0, 5);
        $curEnd = substr($section->end_time, 0, 5);
    }
@endphp

<div class="mb-3">
    <label class="form-label fw-semibold">Periode Semester <span class="text-danger">*</span></label>
    <select class="form-select" name="period_id" required>
        @if(!$isEdit)
            <option value="">-- Pilih Periode Semester --</option>
        @endif
        @foreach($periods as $period)
            <option value="{{ $period->id }}" @selected(old('period_id', $curPeriodId) == $period->id)>{{ $period->name }}</option>
        @endforeach
    </select>
</div>

<div class="mb-3">
    <label class="form-label fw-semibold">Mata Kuliah <span class="text-danger">*</span></label>
    <select class="form-select" name="course_id" required>
        @if(!$isEdit)
            <option value="">-- Pilih Mata Kuliah --</option>
        @endif
        @foreach($courses as $course)
            <option value="{{ $course->id }}" @selected(old('course_id', $curCourseId) == $course->id)>
                [{{ $course->studyProgram->id ?? 'PRODI' }}] {{ $course->id }} — {{ $course->name }}
            </option>
        @endforeach
    </select>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-12">
        <label class="form-label fw-semibold">Dosen Pengampu <span class="text-danger">*</span></label>
        <select class="form-select" name="lecturer_nik" id="lecturerSelect" required>
            <option value="">-- Pilih Dosen Pengampu --</option>
            @foreach($lecturers as $lecturer)
                <option value="{{ $lecturer->id }}" @selected(old('lecturer_nik', $curLecturerNik) == $lecturer->id)>
                    {{ $lecturer->name }}
                </option>
            @endforeach
        </select>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <label class="form-label fw-semibold">Ruangan Laboratorium <span class="text-danger">*</span></label>
        <select class="form-select" name="room_id" required>
            @if(!$isEdit)
                <option value="">-- Pilih Ruangan --</option>
            @endif
            @foreach($rooms as $room)
                <option value="{{ $room->id }}" @selected(old('room_id', $curRoomId) == $room->id)>{{ $room->code }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold">Kode Kelas <span class="text-danger">*</span></label>
        <input class="form-control @error('class_code') is-invalid @enderror" name="class_code" maxlength="3" value="{{ old('class_code', $curClassCode) }}" placeholder="Contoh: A / B / C" required>
        @error('class_code')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold">Tipe Jadwal <span class="text-danger">*</span></label>
        <select class="form-select" name="schedule_type" required>
            <option value="0" @selected(old('schedule_type', $curScheduleType) == 0)>Teori</option>
            <option value="1" @selected(old('schedule_type', $curScheduleType) == 1)>Praktikum</option>
        </select>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <label class="form-label fw-semibold">Hari <span class="text-danger">*</span></label>
        <select class="form-select" name="day_of_week" required>
            @if(!$isEdit)
                <option value="">-- Pilih Hari --</option>
            @endif
            @foreach(['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $idx => $d)
                <option value="{{ $idx + 1 }}" @selected(old('day_of_week', $curDayOfWeek) == $idx + 1)>{{ $d }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold">Jam Mulai <span class="text-danger">*</span></label>
        <select class="form-select" name="start_time" required>
            @if(!$isEdit)
                <option value="">-- Jam Mulai --</option>
            @endif
            @for($h = 7; $h <= 21; $h++)
                @foreach([0, 30] as $m)
                    @php
                        $t = sprintf('%02d:%02d', $h, $m);
                    @endphp
                    <option value="{{ $t }}" @selected(old('start_time', $curStart) === $t)>{{ $t }}</option>
                @endforeach
            @endfor
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold">Jam Selesai <span class="text-danger">*</span></label>
        <select class="form-select" name="end_time" required>
            @if(!$isEdit)
                <option value="">-- Jam Selesai --</option>
            @endif
            @for($h = 7; $h <= 22; $h++)
                @foreach([0, 30] as $m)
                    @if($h === 22 && $m === 30) @continue @endif
                    @php
                        $t = sprintf('%02d:%02d', $h, $m);
                    @endphp
                    <option value="{{ $t }}" @selected(old('end_time', $curEnd) === $t)>{{ $t }}</option>
                @endforeach
            @endfor
        </select>
    </div>
</div>
