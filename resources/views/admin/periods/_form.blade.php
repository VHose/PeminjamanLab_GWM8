@php
    $isEdit = isset($period) && $period !== null;
    $startDateVal = null;
    $endDateVal = null;
    $utsStartVal = null;
    $utsEndVal = null;
    $uasStartVal = null;
    $uasEndVal = null;
    $nameVal = '';
    $activeDefault = true;

    if ($isEdit) {
        $nameVal = $period->name;
        if ($period->start_date) {
            $startDateVal = $period->start_date->toDateString();
        }
        if ($period->end_date) {
            $endDateVal = $period->end_date->toDateString();
        }
        if ($period->uts_start) {
            $utsStartVal = $period->uts_start->toDateString();
        }
        if ($period->uts_end) {
            $utsEndVal = $period->uts_end->toDateString();
        }
        if ($period->uas_start) {
            $uasStartVal = $period->uas_start->toDateString();
        }
        if ($period->uas_end) {
            $uasEndVal = $period->uas_end->toDateString();
        }
        $activeDefault = $period->is_active;
    }
@endphp

<div class="mb-3">
    <label class="form-label fw-semibold">Nama Periode <span class="text-danger">*</span></label>
    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $nameVal) }}" placeholder="Contoh: 2026/2027 Ganjil" required maxlength="20">
    @error('name')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label class="form-label fw-semibold">Tanggal Mulai Kuliah (Wajib Senin) <span class="text-danger">*</span></label>
        <input type="date" name="start_date" class="form-control" value="{{ old('start_date', $startDateVal) }}" required>
    </div>
    <div class="col-md-6">
        <label class="form-label fw-semibold">Tanggal Akhir UAS (end_date) <span class="text-danger">*</span></label>
        <input type="date" name="end_date" class="form-control" value="{{ old('end_date', $endDateVal) }}" required>
    </div>
</div>

<div class="p-3 bg-light rounded border mb-3">
    <h2 class="h6 fw-bold mb-2">Rentang Minggu UTS (Ujian Tengah Semester)</h2>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label small">Mulai UTS</label>
            <input type="date" name="uts_start" class="form-control" value="{{ old('uts_start', $utsStartVal) }}">
        </div>
        <div class="col-md-6">
            <label class="form-label small">Selesai UTS</label>
            <input type="date" name="uts_end" class="form-control" value="{{ old('uts_end', $utsEndVal) }}">
        </div>
    </div>
</div>

<div class="p-3 bg-light rounded border mb-4">
    <h2 class="h6 fw-bold mb-2">Rentang Minggu UAS (Ujian Akhir Semester)</h2>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label small">Mulai UAS</label>
            <input type="date" name="uas_start" class="form-control" value="{{ old('uas_start', $uasStartVal) }}">
        </div>
        <div class="col-md-6">
            <label class="form-label small">Selesai UAS</label>
            <input type="date" name="uas_end" class="form-control" value="{{ old('uas_end', $uasEndVal) }}">
        </div>
    </div>
</div>

<div class="form-check form-switch mb-4">
    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="isActiveCheck" @checked(old('is_active', $activeDefault))>
    <label class="form-check-label fw-semibold" for="isActiveCheck">{{ $activeLabel }}</label>
    @if(!empty($showActiveHint))
        <div class="form-text">Mengaktifkan periode ini akan otomatis menonaktifkan periode aktif yang lain.</div>
    @endif
</div>
