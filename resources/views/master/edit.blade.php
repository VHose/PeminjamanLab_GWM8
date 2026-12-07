@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Ubah {{ $config['label'] }}: {{ $record->id }}</h1>
                <p class="text-secondary mb-0">Perbarui data master sistem.</p>
            </div>
            <a class="btn btn-outline-secondary" href="{{ route('master.index', $type) }}">Kembali</a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <form method="post" action="{{ route('master.update', [$type, $record->id]) }}">
                    @csrf
                    @method('PUT')
                    @include('master._form_fields', ['record' => $record])

                    <div class="d-flex justify-content-end gap-2">
                        <a class="btn btn-outline-secondary" href="{{ route('master.index', $type) }}">Batal</a>
                        <button type="submit" class="btn btn-primary px-4">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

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
