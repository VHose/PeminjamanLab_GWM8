@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3">
                <h1 class="h5 fw-bold mb-0">Ubah Periode Semester: {{ $period->name }}</h1>
            </div>
            <div class="card-body p-4">
                <form method="post" action="{{ route('admin.periods.update', $period) }}">
                    @csrf
                    @method('PUT')
                    @include('admin.periods._form', [
                        'period' => $period,
                        'activeLabel' => 'Periode Aktif Saat Ini',
                        'showActiveHint' => false,
                    ])

                    <div class="d-flex justify-content-between align-items-center">
                        <a href="{{ route('admin.holidays.index', $period) }}" class="btn btn-outline-secondary">
                            Kelola Hari Libur Periode ({{ $period->holidays()->count() }})
                        </a>
                        <div class="d-flex gap-2">
                            <a href="{{ route('admin.periods.index') }}" class="btn btn-outline-secondary">Batal</a>
                            <button type="submit" class="btn btn-primary px-4">Simpan Perubahan</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
