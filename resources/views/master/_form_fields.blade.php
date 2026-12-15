@php
    $isEdit = isset($record) && $record !== null;

    if ($type === 'courses') {
        $idMaxLength = 12;
        $nameMaxLength = 60;
    } elseif ($type === 'rooms') {
        $idMaxLength = 8;
        $nameMaxLength = 25;
    } else {
        $idMaxLength = 5;
        $nameMaxLength = 50;
    }

    $nameVal = '';
    $colorVal = '#E2E3E5';
    $capacityVal = null;
    $prodiVal = null;
    $activeDefault = true;

    if ($isEdit) {
        $nameVal = $record->name;
        if ($record->color_hex) {
            $colorVal = $record->color_hex;
        }
        $capacityVal = $record->capacity;
        $prodiVal = $record->study_program_id;
        $activeDefault = $record->is_active;
    }
@endphp

@if($isEdit)
    <div class="mb-3">
        <label class="form-label fw-semibold">{{ $config['pk_label'] }}</label>
        <input type="text" class="form-control bg-light" value="{{ $record->id }}" disabled readonly>
        <div class="form-text">Kode identitas natural tidak dapat diubah setelah dibuat.</div>
    </div>
@else
    <div class="mb-3">
        <label class="form-label fw-semibold">{{ $config['pk_label'] }} <span class="text-danger">*</span></label>
        <input type="text" name="id" class="form-control @error('id') is-invalid @enderror" value="{{ old('id') }}" required maxlength="{{ $idMaxLength }}">
        @error('id')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
@endif

<div class="mb-3">
    <label class="form-label fw-semibold">Nama {{ $config['label'] }} <span class="text-danger">*</span></label>
    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $nameVal) }}" required maxlength="{{ $nameMaxLength }}">
    @error('name')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

@if($type === 'study-programs')
    <div class="mb-3">
        <label class="form-label fw-semibold">Warna Jadwal <span class="text-danger">*</span></label>
        <div class="d-flex align-items-center gap-2">
            <input type="color" name="color_hex" class="form-control form-control-color" value="{{ old('color_hex', $colorVal) }}" title="Pilih warna untuk jadwal prodi ini">
            <input type="text" class="form-control" style="max-width:120px;" value="{{ old('color_hex', $colorVal) }}" readonly id="colorHexText">
        </div>
        <div class="form-text">Warna yang tampil di grid jadwal untuk mata kuliah prodi ini.</div>
    </div>
@endif

@if($type === 'rooms')
    <div class="mb-3">
        <label class="form-label fw-semibold">Kapasitas (Orang)</label>
        <input type="number" name="capacity" class="form-control" value="{{ old('capacity', $capacityVal) }}" min="1" max="200" placeholder="Contoh: 40">
    </div>
@elseif($type === 'courses')
    <div class="mb-3">
        <label class="form-label fw-semibold">Program Studi <span class="text-danger">*</span></label>
        <select name="study_program_id" class="form-select" required>
            @if(!$isEdit)
                <option value="">-- Pilih Program Studi --</option>
            @endif
            @foreach($studyPrograms as $sp)
                <option value="{{ $sp->id }}" @selected(old('study_program_id', $prodiVal) == $sp->id)>
                    {{ $sp->id }} — {{ $sp->name }}
                </option>
            @endforeach
        </select>
    </div>
@endif

<div class="form-check form-switch mb-4">
    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="activeCheck" @checked(old('is_active', $activeDefault))>
    <label class="form-check-label fw-semibold" for="activeCheck">Status Aktif</label>
</div>

@if($type === 'study-programs')
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const picker = document.querySelector('input[name="color_hex"]');
    const text = document.getElementById('colorHexText');
    if (picker && text) {
        picker.addEventListener('input', function() {
            text.value = this.value.toUpperCase();
        });
    }
});
</script>
@endpush
@endif
