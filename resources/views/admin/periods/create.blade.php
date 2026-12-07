@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <h1 class="h5 fw-bold mb-0">Tambah Periode Semester Akademik</h1>
                    <a href="{{ route('admin.periods.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
                </div>
            </div>
            <div class="card-body p-4">
                <div class="p-3 bg-light border rounded small mb-4 text-secondary">
                    <strong class="text-dark">Ketentuan Periode Akademik:</strong>
                    <ul class="mb-0 ps-3">
                        <li>Tanggal mulai (start_date) <strong class="text-dark">wajib hari Senin</strong> pertama kuliah.</li>
                        <li>Rentang UTS dan UAS harus berada di dalam rentang periode.</li>
                        <li>Rentang UAS harus dimulai setelah rentang UTS berakhir.</li>
                        <li>Jika status "Jadikan Periode Aktif" dicentang, periode lain otomatis dinonaktifkan.</li>
                    </ul>
                </div>

                <form method="post" action="{{ route('admin.periods.store') }}">
                    @csrf
                    @include('admin.periods._form', [
                        'period' => null,
                        'activeLabel' => 'Jadikan Periode Aktif Saat Ini',
                        'showActiveHint' => true,
                    ])

                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('admin.periods.index') }}" class="btn btn-outline-secondary">Batal</a>
                        <button type="submit" class="btn btn-primary px-4">Simpan Periode</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
