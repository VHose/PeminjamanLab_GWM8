@extends('layouts.app')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Persetujuan Akun Visitor</h1>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h5 fw-bold mb-0">Daftar Pendaftar Akun Visitor</h2>
            @if(request('status') || request('search'))
                <div>
                    <a href="{{ route('admin.visitor-approvals.index') }}" class="btn btn-sm btn-outline-secondary">Tampilkan Semua</a>
                </div>
            @endif
        </div>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle text-nowrap mb-0" id="visitorApprovalsTable">
            <thead class="table-light">
                <tr>
                    <th class="text-start" style="width: 80px;">ID</th>
                    <th class="text-start">Nama Pendaftar</th>
                    <th class="text-start">Instansi / Organisasi</th>
                    <th class="text-start">Kontak</th>
                    <th class="text-center">Status Email</th>
                    <th class="text-center">Status Akun</th>
                    <th class="text-start">Waktu Daftar</th>
                    <th class="text-end" style="width: 120px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($users as $user)
                    <tr>
                        <td class="fw-bold">{{ $user->id }}</td>
                        <td>
                            <div class="fw-semibold text-dark">{{ $user->name }}</div>
                            <div class="small text-secondary">{{ $user->email }}</div>
                        </td>
                        <td>
                            @if($user->pic_or_instansi)
                                {{ $user->pic_or_instansi }}
                            @else
                                -
                            @endif
                        </td>
                        <td>
                            <div>
                                @if($user->phone)
                                    {{ $user->phone }}
                                @else
                                    -
                                @endif
                            </div>
                        </td>
                        <td class="text-center">
                            @if($user->email_verified_at)
                                <span class="badge text-bg-success" title="Diverifikasi pada {{ $user->email_verified_at->format('d/m/Y H:i') }}">
                                    Verified
                                </span>
                            @else
                                <span class="badge text-bg-secondary">
                                    Unverified
                                </span>
                            @endif
                        </td>
                        <td class="text-center">
                            @if($user->status === 'pending')
                                <span class="badge text-bg-warning">Menunggu Persetujuan</span>
                            @elseif($user->status === 'active')
                                <span class="badge text-bg-success">Aktif</span>
                            @elseif($user->status === 'rejected')
                                <span class="badge text-bg-danger">Ditolak</span>
                            @else
                                <span class="badge text-bg-secondary">{{ ucfirst($user->status) }}</span>
                            @endif
                        </td>
                        @php
                            $createdOrder = '';
                            $createdDisplay = '-';
                            if ($user->created_at) {
                                $createdOrder = $user->created_at->format('Y-m-d H:i:s');
                                $createdDisplay = $user->created_at->format('d/m/Y H:i');
                            }
                        @endphp
                        <td class="small text-secondary" data-order="{{ $createdOrder }}">
                            {{ $createdDisplay }}
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex justify-content-end gap-1">
                                @if($user->status !== 'active')
                                    <form method="post" action="{{ route('admin.visitor-approvals.approve', $user) }}" class="d-inline m-0" data-confirm="Setujui akun visitor {{ $user->name }}? User akan dapat mengajukan peminjaman lab.">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Setujui Akun" aria-label="Setujui Akun">
                                            @include('partials.icon', ['name' => 'check'])
                                        </button>
                                    </form>
                                @endif

                                @if($user->status !== 'rejected')
                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                        data-bs-toggle="modal"
                                        data-bs-target="#sharedVisitorRejectModal"
                                        data-reject-url="{{ route('admin.visitor-approvals.reject', $user) }}"
                                        data-user-title="{{ $user->name }} ({{ $user->id }})"
                                        data-user-meta="{{ $user->email }} | {{ $user->pic_or_instansi ?? 'Tidak ada instansi' }}"
                                        title="Tolak Akun" aria-label="Tolak Akun">
                                        @include('partials.icon', ['name' => 'close'])
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@include('partials.visitor-reject-modal')

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        window.initAppDataTable('#visitorApprovalsTable', {
            order: [],
            columnDefs: [
                { orderable: false, targets: [2, 3, 7] },
                { searchable: false, targets: [2, 3, 4, 5, 6, 7] }
            ],
            language: {
                search: "Cari Pendaftar:",
                lengthMenu: "Tampilkan _MENU_ data per halaman",
                zeroRecords: "Tidak ada data pendaftar yang cocok.",
                info: "Menampilkan halaman _PAGE_ dari _PAGES_ (Total _TOTAL_ pendaftar)",
                infoEmpty: "Tidak ada data tersedia",
                infoFiltered: "",
                paginate: {
                    first: "Awal",
                    last: "Akhir",
                    next: "Berikutnya",
                    previous: "Sebelumnya"
                }
            }
        });

        window.bindVisitorRejectModal();
    });
</script>
@endpush
@endsection
