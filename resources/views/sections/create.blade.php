@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Tambah Jadwal Kelas</h1>
                <p class="text-secondary mb-0">Tambahkan jadwal perkuliahan rutin mingguan untuk semester aktif.</p>
            </div>
            <a class="btn btn-outline-secondary" href="{{ route('sections.index') }}">Kembali</a>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <form method="post" action="{{ route('sections.store') }}">
                    @csrf
                    @include('sections._form', ['section' => null])

                    <div class="d-flex justify-content-end gap-2">
                        <a class="btn btn-light border" href="{{ route('sections.index') }}">Batal</a>
                        <button type="submit" class="btn btn-primary">Simpan Jadwal Kelas</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
