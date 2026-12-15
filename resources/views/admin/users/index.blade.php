@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">
            @if($canManageUsers)
                Kelola Pengguna, Jabatan & Visitor
            @else
                Persetujuan Akun Visitor
            @endif
        </h1>
    </div>
    @if($canManageUsers)
        <div class="d-flex gap-2 flex-wrap @if($activeTab === 'visitors') d-none @endif" id="userManagementHeaderActions">
            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#uploadStaffModal">
                Upload Staf Lab
            </button>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                + Tambah Pengguna
            </button>
        </div>
    @endif
</div>

@if($canManageUsers)
<ul class="nav nav-tabs mb-4" id="userMgmtTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold @if($activeTab === 'users') active @endif" id="tab-users-btn" data-bs-toggle="tab" data-bs-target="#pane-users" data-tab="users" type="button" role="tab">
            Tab Pengguna
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold d-flex align-items-center gap-2 @if($activeTab === 'visitors') active @endif" id="tab-visitors-btn" data-bs-toggle="tab" data-bs-target="#pane-visitors" data-tab="visitors" type="button" role="tab">
            <span>Tab Visitor</span>
            @if($pendingVisitorBadgeCount > 0)
                <span class="badge rounded-pill bg-warning text-dark">{{ $pendingVisitorBadgeCount }}</span>
            @endif
        </button>
    </li>
</ul>
@endif

<div class="tab-content" id="userMgmtTabContent">
@if($canManageUsers)
<div class="tab-pane fade @if($activeTab === 'users') show active @endif" id="pane-users" role="tabpanel">
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Kategori Peran Aktif (Hari Ini)</label>
                <select id="userRoleFilter" class="form-select form-select-sm">
                    <option value="">Semua Peran</option>
                    @foreach($allRoles as $r)
                        <option value="{{ $r->id }}">
                            {{ str_replace('_', ' ', $r->name) }}
                        </option>
                    @endforeach
                    <option value="visitor">Visitor (Tanpa Peran Aktif Khusus)</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Program Studi</label>
                <select id="userProdiFilter" class="form-select form-select-sm">
                    <option value="">Semua Prodi</option>
                    @foreach($studyPrograms as $sp)
                        <option value="{{ $sp->id }}">
                            {{ $sp->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Status Akun</label>
                <select id="userStatusFilter" class="form-select form-select-sm" data-default="1">
                    <option value="">Semua Status</option>
                    <option value="1" selected>Aktif</option>
                    <option value="0">Nonaktif</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="button" id="btnResetUserFilter" class="btn btn-sm btn-outline-secondary d-none">Reset</button>
            </div>
        </div>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle mb-0" id="usersTable">
            <thead class="table-light">
                <tr>
                    <th class="text-start">Nama Pengguna</th>
                    <th class="text-start">Peran</th>
                    <th class="text-start">Program Studi</th>
                    <th class="text-start" style="width: 210px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($users as $user)
                    @php
                        $isInvalidEmail = str_ends_with($user->email, '@belum-diisi.invalid');
                        $activeUserRoles = $user->userRoles->filter(fn ($ur) => $ur->isActiveOn());
                        $inactiveUserRoles = $user->userRoles->filter(fn ($ur) => ! $ur->isActiveOn());
                        $activeRoleIds = $activeUserRoles->pluck('role_id')->map(fn ($id) => (string) $id)->values()->all();
                        $activeRoleNames = $activeUserRoles->map(fn ($ur) => $ur->role?->name)->filter()->values()->all();

                        $roleAssignmentsMap = [];
                        foreach ($user->userRoles as $ur) {
                            $roleAssignmentsMap[(string) $ur->role_id] = [
                                'start_date' => $ur->start_date?->toDateString() ?? '',
                                'end_date' => $ur->end_date?->toDateString() ?? '',
                                'status' => $ur->tenureStatus(),
                            ];
                        }

                        if ($user->is_active) {
                            $rowStatusStr = '1';
                            $toggleBtnClass = 'btn-outline-danger';
                            $toggleTitle = 'Nonaktifkan';
                            $toggleIcon = 'close';
                        } else {
                            $rowStatusStr = '0';
                            $toggleBtnClass = 'btn-outline-success';
                            $toggleTitle = 'Aktifkan';
                            $toggleIcon = 'check';
                        }
                    @endphp
                    <tr
                        data-user-slug="{{ Str::slug($user->id) }}"
                        data-prodi="{{ $user->study_program_id ?? '' }}"
                        data-status="{{ $rowStatusStr }}"
                        data-active-role-ids='@json($activeRoleIds)'
                        data-active-role-names='@json($activeRoleNames)'
                        data-role-assignments='@json($roleAssignmentsMap)'
                    >
                        <td class="text-start">
                            <div class="fw-semibold">{{ $user->name }}</div>
                            <div class="small text-muted">
                                @if($isInvalidEmail)
                                    <span class="text-danger fw-semibold">{{ $user->email }}</span>
                                    <span class="badge text-bg-danger ms-1">Invalid</span>
                                @else
                                    {{ $user->email }}
                                @endif
                            </div>
                            @if($user->phone)
                                <div class="small text-muted">{{ $user->phone }}</div>
                            @endif
                        </td>
                        <td class="text-start">
                            @if($activeUserRoles->isNotEmpty())
                                @foreach($activeUserRoles as $uRole)
                                    @php
                                        $rName = $uRole->role->name ?? '-';
                                    @endphp
                                    <div class="mb-1">
                                        <div class="fw-semibold text-dark">{{ str_replace('_', ' ', $rName) }}</div>
                                        @if($uRole->end_date)
                                            <div class="small text-muted text-nowrap">(s/d {{ \App\Support\DateFormatter::shortDate($uRole->end_date) }})</div>
                                        @endif
                                    </div>
                                @endforeach
                            @else
                                <span class="text-secondary fw-medium">Visitor</span>
                            @endif

                            @if($inactiveUserRoles->isNotEmpty())
                                <div class="mt-1">
                                    @foreach($inactiveUserRoles as $inRole)
                                        @php
                                            $inName = str_replace('_', ' ', $inRole->role->name ?? '-');
                                            $inStatus = $inRole->tenureStatus();
                                        @endphp
                                        @if($inStatus === 'expired')
                                            <div class="mb-1">
                                                <div class="fw-medium text-danger" title="Masa jabatan berakhir {{ \App\Support\DateFormatter::shortDate($inRole->end_date) }}">
                                                    {{ $inName }}
                                                </div>
                                                <div class="small text-danger text-nowrap">(Berakhir {{ \App\Support\DateFormatter::shortDate($inRole->end_date) }})</div>
                                            </div>
                                        @elseif($inStatus === 'upcoming')
                                            <div class="mb-1">
                                                <div class="fw-medium text-secondary" title="Berlaku mulai {{ \App\Support\DateFormatter::shortDate($inRole->start_date) }}">
                                                    {{ $inName }}
                                                </div>
                                                <div class="small text-secondary text-nowrap">(Mulai {{ \App\Support\DateFormatter::shortDate($inRole->start_date) }})</div>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td class="text-start">{{ $user->studyProgram->name ?? '-' }}</td>
                        <td class="text-start text-nowrap">
                            <div class="d-inline-flex gap-1 align-items-center">
                                <button type="button" class="btn btn-sm btn-outline-primary"
                                    data-bs-toggle="modal"
                                    data-bs-target="#sharedRoleModal"
                                    data-user-id="{{ $user->id }}"
                                    data-user-name="{{ $user->name }}">
                                    Kelola Peran
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                    data-bs-toggle="modal"
                                    data-bs-target="#sharedResetPasswordModal"
                                    data-user-id="{{ $user->id }}"
                                    data-user-name="{{ $user->name }}"
                                    data-reset-url="{{ route('admin.users.resetPassword', $user) }}">
                                    Reset Sandi
                                </button>
                                @if($user->id !== auth()->id())
                                    <form method="post" action="{{ route('admin.users.toggle', $user) }}" class="d-inline m-0" data-confirm="Ubah status aktif akun ini?">
                                        @csrf
                                        <button type="submit" class="btn btn-sm {{ $toggleBtnClass }}" title="{{ $toggleTitle }}" aria-label="{{ $toggleTitle }}">
                                            @include('partials.icon', ['name' => $toggleIcon])
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
</div>
@endif

<div class="tab-pane fade @if($activeTab === 'visitors') show active @endif" id="pane-visitors" role="tabpanel">
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h5 fw-bold mb-0">Daftar Pendaftar Akun Visitor (Email Terverifikasi)</h2>
            @if(request('status') || request('search'))
                <div>
                    <a href="{{ route('admin.users.index', ['tab' => 'visitors']) }}" class="btn btn-sm btn-outline-secondary">Tampilkan Semua</a>
                </div>
            @endif
        </div>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle mb-0" id="visitorApprovalsTable">
            <thead class="table-light">
                <tr>
                    <th class="text-start">Nama Pendaftar</th>
                    <th class="text-start">Instansi / Organisasi</th>
                    <th class="text-start">Kontak</th>
                    <th class="text-center">Status Akun</th>
                    <th class="text-start">Waktu Daftar</th>
                    <th class="text-start" style="width: 120px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($visitorUsers as $vUser)
                    @php
                        $vCreatedOrder = '';
                        $vCreatedDisplay = '-';
                        if ($vUser->created_at) {
                            $vCreatedOrder = $vUser->created_at->format('Y-m-d H:i:s');
                            $vCreatedDisplay = \App\Support\DateFormatter::shortDateTime($vUser->created_at);
                        }
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-semibold text-dark">{{ $vUser->name }}</div>
                            <div class="small text-secondary">
                                {{ $vUser->email }}
                                <span class="badge text-bg-success ms-1">Verified</span>
                            </div>
                        </td>
                        <td>
                            @if($vUser->pic_or_instansi)
                                {{ $vUser->pic_or_instansi }}
                            @else
                                -
                            @endif
                        </td>
                        <td>
                            @if($vUser->phone)
                                {{ $vUser->phone }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-center">
                            @if($vUser->status === 'pending')
                                <span class="badge text-bg-warning">Menunggu Persetujuan</span>
                            @elseif($vUser->status === 'active')
                                <span class="badge text-bg-success">Aktif</span>
                            @elseif($vUser->status === 'rejected')
                                <span class="badge text-bg-danger">Ditolak</span>
                            @else
                                <span class="badge text-bg-secondary">{{ ucfirst($vUser->status) }}</span>
                            @endif
                        </td>
                        <td class="small text-secondary" data-order="{{ $vCreatedOrder }}">
                            {{ $vCreatedDisplay }}
                        </td>
                        <td class="text-start">
                            <div class="d-inline-flex justify-content-start gap-1">
                                @if($vUser->status !== 'active')
                                    <form method="post" action="{{ route('admin.visitor-approvals.approve', $vUser) }}" class="d-inline m-0" data-confirm="Setujui akun visitor {{ $vUser->name }}? User akan dapat mengajukan peminjaman lab.">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Setujui Akun" aria-label="Setujui Akun">
                                            @include('partials.icon', ['name' => 'check'])
                                        </button>
                                    </form>
                                @endif

                                @if($vUser->status !== 'rejected')
                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                        data-bs-toggle="modal"
                                        data-bs-target="#sharedVisitorRejectModal"
                                        data-reject-url="{{ route('admin.visitor-approvals.reject', $vUser) }}"
                                        data-user-title="{{ $vUser->name }}"
                                        data-user-meta="{{ $vUser->email }} | {{ $vUser->pic_or_instansi ?? 'Tidak ada instansi' }}"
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
</div>
</div>

@include('partials.visitor-reject-modal')

@if($canManageUsers)
<div class="modal fade text-start" id="sharedRoleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Kelola Peran & Masa Jabatan: <span id="sharedRoleUserName">-</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" id="sharedRoleForm" action="">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="row g-2">
                        @foreach($allRoles as $role)
                            @if($role->name !== 'Visitor')
                                @php
                                    $requiresTenure = in_array($role->name, \App\Models\UserRole::TENURE_ROLES, true);
                                    $isRestrictedAdmin = $role->name === 'Admin' && ! $isCurrentUserAdmin;
                                @endphp
                                <div class="col-12">
                                    <div class="p-3 border rounded bg-light role-assignment-card" data-role-id="{{ $role->id }}" data-requires-tenure="{{ $requiresTenure ? '1' : '0' }}">
                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                            <div class="form-check m-0">
                                                <input class="form-check-input user-role-checkbox"
                                                    type="checkbox"
                                                    name="role_ids[]"
                                                    value="{{ $role->id }}"
                                                    id="shared_role_{{ $role->id }}"
                                                    @if($isRestrictedAdmin) disabled @endif>
                                                <label class="form-check-label fw-semibold ms-1" for="shared_role_{{ $role->id }}">
                                                    {{ str_replace('_', ' ', $role->name) }}
                                                </label>
                                            </div>
                                            @if($role->name === 'Admin')
                                                <span class="small fw-semibold text-dark">Permanen (Tanpa Batas Tanggal)</span>
                                            @elseif($role->name === 'Dosen')
                                                <span class="small fw-medium text-secondary">Identitas Pengajar Permanen</span>
                                            @else
                                                <span class="small text-secondary tenure-status-hint">Wajib Atur Tanggal Mulai & Selesai</span>
                                            @endif
                                        </div>

                                        @if($requiresTenure)
                                            <div class="row g-2 mt-2 role-tenure-dates-box d-none">
                                                <div class="col-md-6">
                                                    <label class="form-label small fw-semibold mb-1">Tanggal Mulai Menjabat <span class="text-danger">*</span></label>
                                                    <input type="date" name="role_dates[{{ $role->id }}][start_date]" class="form-control form-control-sm role-start-date">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small fw-semibold mb-1">Tanggal Selesai Menjabat <span class="text-danger">*</span></label>
                                                    <input type="date" name="role_dates[{{ $role->id }}][end_date]" class="form-control form-control-sm role-end-date">
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-primary">Simpan Peran</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade text-start" id="sharedResetPasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Reset Kata Sandi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" id="sharedResetPasswordForm" action="">
                @csrf
                <div class="modal-body">
                    <p class="small text-secondary mb-3">
                        Mereset kata sandi untuk <strong id="sharedResetUserName">-</strong> (ID: <span id="sharedResetUserId">-</span>).
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kata Sandi Baru</label>
                        <input type="password" name="password" class="form-control" required minlength="8" placeholder="Minimal 8 karakter">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Konfirmasi Kata Sandi Baru</label>
                        <input type="password" name="password_confirmation" class="form-control" required minlength="8" placeholder="Ketik ulang kata sandi baru">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger">Simpan Sandi Baru</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="addUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Tambah Pengguna Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="{{ route('admin.users.store') }}">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">NIK / ID Pengguna <span class="text-danger">*</span></label>
                        <input type="text" name="id" class="form-control font-monospace" required placeholder="Contoh: 720099 / ADM002 / V000005" maxlength="10">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required placeholder="Nama lengkap pengguna">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" required placeholder="email@maranatha.ac.id">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Nomor Telepon / WA</label>
                        <input type="text" name="phone" class="form-control" placeholder="Contoh: 08123456789">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Program Studi</label>
                        <select name="study_program_id" class="form-select">
                            <option value="">-- Tanpa Prodi (Umum / Eksternal) --</option>
                            @foreach($studyPrograms as $sp)
                                <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Peran Awal</label>
                        <select name="role_id" class="form-select" id="addUserRoleSelect">
                            @foreach($allRoles as $role)
                                @if($role->name !== 'Admin' || $isCurrentUserAdmin)
                                    <option value="{{ $role->id }}" data-role-name="{{ $role->name }}" @if($role->name === 'Visitor') selected @endif>
                                        {{ str_replace('_', ' ', $role->name) }}
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-2 mb-3 d-none" id="addUserTenureDatesRow">
                        <div class="col-6">
                            <label class="form-label fw-semibold">Tanggal Mulai Berlaku <span class="text-danger">*</span></label>
                            <input type="date" name="start_date" id="addUserStartDate" class="form-control" value="{{ now()->toDateString() }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Tanggal Selesai Berlaku <span class="text-danger">*</span></label>
                            <input type="date" name="end_date" id="addUserEndDate" class="form-control" value="{{ now()->addMonths(6)->toDateString() }}">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kata Sandi <span class="text-danger">*</span></label>
                        <input type="password" name="password" id="addUserPassword" class="form-control" required minlength="8" placeholder="Minimal 8 karakter">
                        <div class="form-text small d-none text-primary" id="addUserDosenPwdHint">Otomatis diisi 2x NIK untuk peran Dosen (dapat disesuaikan bila perlu).</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Konfirmasi Kata Sandi <span class="text-danger">*</span></label>
                        <input type="password" name="password_confirmation" id="addUserPasswordConfirm" class="form-control" required minlength="8" placeholder="Ulangi kata sandi">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Pengguna</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="uploadStaffModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Upload Massal Staf Lab (CSV / XLSX)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="{{ route('admin.user-roles.upload') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="p-3 bg-light border rounded mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="small text-secondary">
                            <strong class="text-dark d-block">Template Format Upload Staf Lab</strong>
                            Kolom: <strong>NIK / NRP, Nama Lengkap, Email, Peran, Kode Prodi</strong> atau format <strong>NRP, Nama, Lab, Jabatan</strong> (email &amp; prodi otomatis)
                        </div>
                        <div class="d-flex gap-2">
                            <a href="{{ route('admin.user-roles.template', 'xlsx') }}" class="btn btn-sm btn-outline-success fw-semibold">Unduh Template (.xlsx)</a>
                            <a href="{{ route('admin.user-roles.template', 'csv') }}" class="btn btn-sm btn-outline-secondary fw-semibold">Unduh Template (.csv)</a>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Tanggal Mulai Berlaku <span class="text-danger">*</span></label>
                            <input type="date" name="start_date" class="form-control" value="{{ now()->toDateString() }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Tanggal Selesai Berlaku <span class="text-danger">*</span></label>
                            <input type="date" name="end_date" class="form-control" value="{{ now()->addMonths(6)->toDateString() }}" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Upload Berkas File (CSV atau XLSX)</label>
                        <input type="file" name="staff_file" class="form-control" accept=".csv,.txt,.xlsx,.xls">
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">Atau Tempel Teks Daftar Staf (CSV / Salin dari Excel: NRP, Nama, Lab, Jabatan):</label>
                        <textarea name="staff_text" rows="4" class="form-control font-monospace small" placeholder="2472026&#9;Valentino Hose&#9;Software Engineering&#9;Koordinator Tim&#10;STF001, Budi Santoso, budi@maranatha.ac.id, Staf_Lab, 72"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Unggah & Terapkan Peran</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    if ($('#usersTable').length) {
        const table = window.initAppDataTable('#usersTable', {
            order: [[0, 'asc']],
            columnDefs: [
                { orderable: false, targets: [1, 2, 3] },
                { searchable: false, targets: [3] }
            ]
        }, function(rowNode) {
            const roleVal = $('#userRoleFilter').val();
            const prodiVal = $('#userProdiFilter').val();
            const statusVal = $('#userStatusFilter').val();

            if (roleVal) {
                let activeRoleIds = [];
                let activeRoleNames = [];
                try {
                    activeRoleIds = JSON.parse(rowNode.getAttribute('data-active-role-ids') || '[]');
                    activeRoleNames = JSON.parse(rowNode.getAttribute('data-active-role-names') || '[]');
                } catch (e) {}

                if (roleVal === 'visitor') {
                    const hasSpecialRole = activeRoleNames.some(function(n) { return n !== 'Visitor'; });
                    if (hasSpecialRole) return false;
                } else {
                    if (!activeRoleIds.includes(String(roleVal))) return false;
                }
            }

            if (prodiVal !== '') {
                const rowProdi = rowNode.getAttribute('data-prodi') || '';
                if (rowProdi !== prodiVal) return false;
            }

            if (statusVal !== '') {
                const rowStatus = rowNode.getAttribute('data-status') || '';
                if (rowStatus !== statusVal) return false;
            }

            return true;
        });

        const userRolesUpdateBaseUrl = @json(url('/admin/user-roles/user'));
        const todayIso = @json(now()->toDateString());
        const defaultEndIso = @json(now()->addMonths(6)->toDateString());

        const sharedRoleModalEl = document.getElementById('sharedRoleModal');
        if (sharedRoleModalEl) {
            function syncRoleCardDates(card) {
                const cb = card.querySelector('.user-role-checkbox');
                const requiresTenure = card.getAttribute('data-requires-tenure') === '1';
                const datesBox = card.querySelector('.role-tenure-dates-box');
                if (!requiresTenure || !datesBox) return;

                const startInp = datesBox.querySelector('.role-start-date');
                const endInp = datesBox.querySelector('.role-end-date');
                const checked = Boolean(cb && cb.checked);

                datesBox.classList.toggle('d-none', !checked);
                if (startInp) {
                    startInp.required = checked;
                    if (checked && !startInp.value) startInp.value = todayIso;
                }
                if (endInp) {
                    endInp.required = checked;
                    if (checked && !endInp.value) endInp.value = defaultEndIso;
                }
            }

            sharedRoleModalEl.querySelectorAll('.role-assignment-card').forEach(function(card) {
                const cb = card.querySelector('.user-role-checkbox');
                if (cb) {
                    cb.addEventListener('change', function() {
                        syncRoleCardDates(card);
                    });
                }
            });

            sharedRoleModalEl.addEventListener('show.bs.modal', function(event) {
                const btn = event.relatedTarget;
                if (!btn) return;
                const userId = btn.getAttribute('data-user-id') || '';
                const userName = btn.getAttribute('data-user-name') || '-';
                const rowNode = btn.closest('tr');

                let assignments = {};
                try {
                    assignments = JSON.parse(rowNode?.getAttribute('data-role-assignments') || '{}');
                } catch (e) {}

                document.getElementById('sharedRoleUserName').textContent = userName;
                document.getElementById('sharedRoleForm').action = userRolesUpdateBaseUrl + '/' + encodeURIComponent(userId);

                sharedRoleModalEl.querySelectorAll('.role-assignment-card').forEach(function(card) {
                    const roleId = String(card.getAttribute('data-role-id') || '');
                    const cb = card.querySelector('.user-role-checkbox');
                    const assignment = assignments[roleId] || null;
                    if (cb) {
                        cb.checked = Boolean(assignment);
                    }

                    const startInp = card.querySelector('.role-start-date');
                    const endInp = card.querySelector('.role-end-date');
                    if (startInp) startInp.value = assignment?.start_date || '';
                    if (endInp) endInp.value = assignment?.end_date || '';

                    syncRoleCardDates(card);
                });
            });
        }

        const sharedResetModalEl = document.getElementById('sharedResetPasswordModal');
        if (sharedResetModalEl) {
            sharedResetModalEl.addEventListener('show.bs.modal', function(event) {
                const btn = event.relatedTarget;
                if (!btn) return;
                document.getElementById('sharedResetUserName').textContent = btn.getAttribute('data-user-name') || '-';
                document.getElementById('sharedResetUserId').textContent = btn.getAttribute('data-user-id') || '-';
                const form = document.getElementById('sharedResetPasswordForm');
                form.action = btn.getAttribute('data-reset-url') || '';
                form.querySelectorAll('input[type="password"]').forEach(function(inp) { inp.value = ''; });
            });
        }

        const defaultUserStatus = String($('#userStatusFilter').attr('data-default') || '1');

        function syncUserResetBtn() {
            const hasFilter = $('#userRoleFilter').val() !== ''
                || $('#userProdiFilter').val() !== ''
                || String($('#userStatusFilter').val() || '') !== defaultUserStatus;
            $('#btnResetUserFilter').toggleClass('d-none', !hasFilter);
        }

        $('#userRoleFilter, #userProdiFilter, #userStatusFilter').on('change', function() {
            syncUserResetBtn();
            table.draw();
        });

        $('#btnResetUserFilter').on('click', function() {
            $('#userRoleFilter, #userProdiFilter').val('');
            $('#userStatusFilter').val(defaultUserStatus);
            syncUserResetBtn();
            table.draw();
        });

        syncUserResetBtn();

        const addModal = document.getElementById('addUserModal');
        if (addModal) {
            const nikInput = addModal.querySelector('input[name="id"]');
            const roleSelect = document.getElementById('addUserRoleSelect');
            const pwdInput = document.getElementById('addUserPassword');
            const pwdConfirmInput = document.getElementById('addUserPasswordConfirm');
            const pwdHint = document.getElementById('addUserDosenPwdHint');
            const tenureRow = document.getElementById('addUserTenureDatesRow');
            const startInput = document.getElementById('addUserStartDate');
            const endInput = document.getElementById('addUserEndDate');
            const tenureRoles = ['Kepala_Lab', 'Kepala_Prodi', 'Staf_Lab'];
            let pwdManuallyEdited = false;

            function syncAddUserRoleFields() {
                if (!roleSelect) return;
                const roleName = roleSelect.options[roleSelect.selectedIndex]?.dataset?.roleName || '';
                const isDosen = roleName === 'Dosen';
                const needsTenure = tenureRoles.includes(roleName);

                if (pwdHint) {
                    pwdHint.classList.toggle('d-none', !isDosen);
                }
                if (isDosen && nikInput && pwdInput && pwdConfirmInput && !pwdManuallyEdited) {
                    const nik = (nikInput.value || '').trim();
                    const doubled = nik !== '' ? (nik + nik) : '';
                    pwdInput.value = doubled;
                    pwdConfirmInput.value = doubled;
                }

                if (tenureRow) {
                    tenureRow.classList.toggle('d-none', !needsTenure);
                }
                if (startInput) startInput.required = needsTenure;
                if (endInput) endInput.required = needsTenure;
            }

            if (pwdInput) {
                pwdInput.addEventListener('input', function() { pwdManuallyEdited = this.value !== ''; });
            }
            if (nikInput) {
                nikInput.addEventListener('input', syncAddUserRoleFields);
            }
            if (roleSelect) {
                roleSelect.addEventListener('change', function() {
                    pwdManuallyEdited = false;
                    syncAddUserRoleFields();
                });
                syncAddUserRoleFields();
            }
        }
    }

    if ($('#visitorApprovalsTable').length) {
        window.initAppDataTable('#visitorApprovalsTable', {
            order: [],
            columnDefs: [
                { orderable: false, targets: [1, 2, 3, 5] },
                { searchable: false, targets: [1, 2, 3, 4, 5] }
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
    }

    window.bindVisitorRejectModal();

    $('#userMgmtTabs button[data-bs-toggle="tab"]').on('shown.bs.tab', function (event) {
        const targetTab = event.target.getAttribute('data-tab') || 'users';
        const actions = document.getElementById('userManagementHeaderActions');
        if (actions) {
            actions.classList.toggle('d-none', targetTab === 'visitors');
        }
        if (typeof $.fn.dataTable !== 'undefined') {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }
        if (window.history && window.history.replaceState) {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', targetTab);
            window.history.replaceState(null, '', url.toString());
        }
    });
});
</script>
@endpush
