@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">
            @if($canManageUsers)
                Kelola Pengguna & Visitor
            @else
                Persetujuan Akun Visitor
            @endif
        </h1>
    </div>
    @if($canManageUsers)
        <div class="d-flex gap-2 flex-wrap @if($activeTab === 'visitors') d-none @endif" id="userManagementHeaderActions">
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#copyRolesModal">
                Salin Peran per Periode
            </button>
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
                <label class="form-label small fw-semibold text-secondary mb-1">Periode Semester</label>
                <select id="userPeriodFilter" class="form-select form-select-sm" data-default="{{ $selectedPeriodId }}">
                    @foreach($allPeriods as $p)
                        <option value="{{ $p->id }}" data-period-name="{{ $p->name }}" @if((int) $selectedPeriodId === (int) $p->id) selected @endif>
                            {{ $p->name }} @if($p->is_active) (Aktif) @endif
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Kategori Peran</label>
                <select id="userRoleFilter" class="form-select form-select-sm">
                    <option value="">Semua Peran</option>
                    @foreach($allRoles as $r)
                        <option value="{{ $r->id }}">
                            {{ str_replace('_', ' ', $r->name) }}
                        </option>
                    @endforeach
                    <option value="visitor">Visitor (Tanpa Peran Khusus)</option>
                </select>
            </div>
            <div class="col-md-2">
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
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-secondary mb-1">Status Akun</label>
                <select id="userStatusFilter" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="1">Aktif</option>
                    <option value="0">Nonaktif</option>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="button" id="btnResetUserFilter" class="btn btn-sm btn-outline-secondary d-none">Reset</button>
            </div>
        </div>
    </div>
    <div class="card-body p-3">
        <table class="table table-hover align-middle text-nowrap mb-0" id="usersTable">
            <thead class="table-light">
                <tr>
                    <th class="text-start">NIK / ID</th>
                    <th class="text-start">Nama Pengguna</th>
                    <th class="text-start">Email</th>
                    <th class="text-start">Program Studi</th>
                    <th class="text-start" id="periodRoleHeader">Peran</th>
                    <th class="text-start">Status</th>
                    <th class="text-start" style="width: 200px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($users as $user)
                    @php
                        $isInvalidEmail = str_ends_with($user->email, '@belum-diisi.invalid');
                        $userPeriodRoles = $user->userRoles->filter(function ($ur) use ($selectedPeriodId) {
                            return (int) $ur->period_id === (int) $selectedPeriodId || $ur->period_id === null;
                        });
                        $otherRoles = [];
                        foreach ($user->userRoles as $ur) {
                            if ($ur->role && $ur->role->name) {
                                $otherRoles[$ur->role->name] = true;
                            }
                        }
                        $isGlobalAdmin = isset($otherRoles['Admin']);

                        $rolesByPeriod = [];
                        foreach ($allPeriods as $p) {
                            $pRoles = [];
                            foreach ($user->userRoles as $ur) {
                                if ((int) $ur->period_id === (int) $p->id || $ur->period_id === null) {
                                    $rawRoleName = '';
                                    $displayRoleName = '-';
                                    if ($ur->role && $ur->role->name) {
                                        $rawRoleName = $ur->role->name;
                                        $displayRoleName = str_replace('_', ' ', $rawRoleName);
                                    }
                                    $pRoles[] = [
                                        'id' => (string) $ur->role_id,
                                        'name' => $displayRoleName,
                                        'raw' => $rawRoleName,
                                    ];
                                }
                            }
                            $rolesByPeriod[(string) $p->id] = $pRoles;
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

                        if ($isGlobalAdmin) {
                            $globalAdminStr = '1';
                        } else {
                            $globalAdminStr = '0';
                        }
                    @endphp
                    <tr
                        data-user-slug="{{ Str::slug($user->id) }}"
                        data-prodi="{{ $user->study_program_id ?? '' }}"
                        data-status="{{ $rowStatusStr }}"
                        data-global-admin="{{ $globalAdminStr }}"
                        data-roles-by-period='@json($rolesByPeriod)'
                    >
                        <td class="fw-bold font-monospace text-primary text-start">{{ $user->id }}</td>
                        <td class="fw-semibold text-start">
                            {{ $user->name }}
                            @if($user->phone)
                                <div class="small text-muted">{{ $user->phone }}</div>
                            @endif
                        </td>
                        <td class="text-start">
                            @if($isInvalidEmail)
                                <span class="text-danger fw-semibold">{{ $user->email }}</span>
                                <span class="badge text-bg-danger ms-1">Invalid</span>
                            @else
                                {{ $user->email }}
                            @endif
                        </td>
                        <td class="text-start">{{ $user->studyProgram->name ?? '-' }}</td>
                        <td class="text-start user-period-roles-cell">
                            @if($userPeriodRoles->isNotEmpty())
                                @foreach($userPeriodRoles as $uRole)
                                    <span class="badge bg-primary mb-1">{{ str_replace('_', ' ', $uRole->role->name ?? '-') }}</span>
                                @endforeach
                            @elseif($isGlobalAdmin)
                                <span class="badge bg-dark mb-1">Admin</span>
                            @else
                                <span class="badge bg-light text-secondary border">Visitor</span>
                            @endif
                        </td>
                        <td class="text-start">
                            @if($user->is_active)
                                <span class="badge bg-success">Aktif</span>
                            @else
                                <span class="badge bg-danger">Nonaktif</span>
                            @endif
                        </td>
                        <td class="text-start">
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
                    <th class="text-end" style="width: 120px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($visitorUsers as $vUser)
                    @php
                        $vCreatedOrder = '';
                        $vCreatedDisplay = '-';
                        if ($vUser->created_at) {
                            $vCreatedOrder = $vUser->created_at->format('Y-m-d H:i:s');
                            $vCreatedDisplay = $vUser->created_at->format('d/m/Y H:i');
                        }
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-semibold text-dark">{{ $vUser->name }}</div>
                            <div class="small text-secondary">
                                {{ $vUser->email }}
                                <span class="badge text-bg-success ms-1" title="Diverifikasi pada {{ $vUser->email_verified_at?->format('d/m/Y H:i') }}">Verified</span>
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
                        <td class="text-end">
                            <div class="d-inline-flex justify-content-end gap-1">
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
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Kelola Peran: <span id="sharedRoleUserName">-</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" id="sharedRoleForm" action="">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="row g-2">
                        @foreach($allRoles as $role)
                            @if($role->name !== 'Visitor')
                                <div class="col-6">
                                    <div class="form-check p-2 border rounded bg-light">
                                        <input class="form-check-input ms-1 user-role-checkbox" type="checkbox" name="role_ids[]" value="{{ $role->id }}" id="shared_role_{{ $role->id }}">
                                        <label class="form-check-label fw-semibold ms-2" for="shared_role_{{ $role->id }}">
                                            {{ str_replace('_', ' ', $role->name) }}
                                        </label>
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
                        <label class="form-label fw-semibold">Peran Awal (Periode Aktif)</label>
                        <select name="role_id" class="form-select" id="addUserRoleSelect">
                            @foreach($allRoles as $role)
                                <option value="{{ $role->id }}" data-role-name="{{ $role->name }}" @if($role->name === 'Visitor') selected @endif>
                                    {{ str_replace('_', ' ', $role->name) }}
                                </option>
                            @endforeach
                        </select>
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

<div class="modal fade" id="copyRolesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Salin Penugasan Peran Antar Periode</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="{{ route('admin.period-roles.copy') }}">
                @csrf
                <div class="modal-body">
                    <p class="small text-secondary mb-3">
                        Fitur ini akan menyalin seluruh peran staf/dosen/kaprodi/kalab dari periode asal ke periode tujuan tanpa menimpa peran yang sudah ada.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Dari Periode (Sumber):</label>
                        <select name="from_period_id" class="form-select" required>
                            @foreach($allPeriods as $p)
                                <option value="{{ $p->id }}" @if((int) $selectedPeriodId !== (int) $p->id) selected @endif>
                                    {{ $p->name }} @if($p->is_active) (Aktif) @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Ke Periode (Tujuan):</label>
                        <select name="to_period_id" class="form-select" required>
                            @foreach($allPeriods as $p)
                                <option value="{{ $p->id }}" @if((int) $selectedPeriodId === (int) $p->id) selected @endif>
                                    {{ $p->name }} @if($p->is_active) (Aktif) @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Salin Peran Sekarang</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="uploadStaffModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Upload Daftar Staf Lab / Dosen (CSV/Teks)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="{{ route('admin.period-roles.upload') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Pilih Periode Tujuan:</label>
                        <select name="period_id" class="form-select" required>
                            @foreach($allPeriods as $p)
                                <option value="{{ $p->id }}" @if((int) $selectedPeriodId === (int) $p->id) selected @endif>
                                    {{ $p->name }} @if($p->is_active) (Aktif) @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Upload Berkas File (CSV atau XLSX)</label>
                        <input type="file" name="staff_file" class="form-control" accept=".csv,.txt,.xlsx">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Atau Tempel Teks Daftar Staf (Format: NIK, Nama, Email, Peran, KodeProdi):</label>
                        <textarea name="staff_text" rows="5" class="form-control font-monospace small" placeholder="STF001, Budi Santoso, budi@maranatha.ac.id, Staf_Lab, 72&#10;720099, Dosen Tamu, dosentamu@maranatha.ac.id, Dosen, 72"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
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
            order: [[1, 'asc']],
            columnDefs: [
                { orderable: false, targets: [3, 4, 5, 6] },
                { searchable: false, targets: [6] }
            ]
        }, function(rowNode) {
            const periodId = String($('#userPeriodFilter').val() || '');
            const roleVal = $('#userRoleFilter').val();
            const prodiVal = $('#userProdiFilter').val();
            const statusVal = $('#userStatusFilter').val();

            if (roleVal) {
                let rolesByPeriod = {};
                try {
                    rolesByPeriod = JSON.parse(rowNode.getAttribute('data-roles-by-period') || '{}');
                } catch (e) {}
                const pRoles = rolesByPeriod[periodId] || [];

                if (roleVal === 'visitor') {
                    const hasSpecialRole = pRoles.some(function(r) { return r.raw !== 'Visitor'; });
                    if (hasSpecialRole) return false;
                } else {
                    const hasRole = pRoles.some(function(r) { return String(r.id) === String(roleVal); });
                    if (!hasRole) return false;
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

        const periodRolesBaseUrl = @json(url('/admin/period-roles'));

        function updatePeriodDisplay() {
            const periodId = String($('#userPeriodFilter').val() || '');
            const periodName = $('#userPeriodFilter option:selected').data('period-name') || 'Periode Ini';
            $('#periodRoleHeader').text('Peran (' + periodName + ')');

            table.rows().nodes().each(function(rowNode) {
                let rolesByPeriod = {};
                try {
                    rolesByPeriod = JSON.parse(rowNode.getAttribute('data-roles-by-period') || '{}');
                } catch (e) {}
                const pRoles = rolesByPeriod[periodId] || [];
                const isGlobalAdmin = rowNode.getAttribute('data-global-admin') === '1';
                const cell = rowNode.querySelector('.user-period-roles-cell');

                if (cell) {
                    if (pRoles.length > 0) {
                        cell.innerHTML = pRoles.map(function(r) {
                            return '<span class="badge bg-primary mb-1 me-1">' + window.escapeHtml(r.name) + '</span>';
                        }).join('');
                    } else if (isGlobalAdmin) {
                        cell.innerHTML = '<span class="badge bg-dark mb-1">Admin</span>';
                    } else {
                        cell.innerHTML = '<span class="badge bg-light text-secondary border">Visitor</span>';
                    }
                }
            });
        }

        const sharedRoleModalEl = document.getElementById('sharedRoleModal');
        if (sharedRoleModalEl) {
            sharedRoleModalEl.addEventListener('show.bs.modal', function(event) {
                const btn = event.relatedTarget;
                if (!btn) return;
                const userId = btn.getAttribute('data-user-id') || '';
                const userName = btn.getAttribute('data-user-name') || '-';
                const periodId = String($('#userPeriodFilter').val() || '');
                const rowNode = btn.closest('tr');

                let rolesByPeriod = {};
                try {
                    rolesByPeriod = JSON.parse(rowNode?.getAttribute('data-roles-by-period') || '{}');
                } catch (e) {}
                const pRoles = rolesByPeriod[periodId] || [];
                const activeIds = pRoles.map(function(r) { return String(r.id); });

                document.getElementById('sharedRoleUserName').textContent = userName;
                document.getElementById('sharedRoleForm').action = periodRolesBaseUrl + '/' + encodeURIComponent(periodId) + '/' + encodeURIComponent(userId);
                sharedRoleModalEl.querySelectorAll('.user-role-checkbox').forEach(function(cb) {
                    cb.checked = activeIds.includes(String(cb.value));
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

        function syncUserResetBtn() {
            const defaultPeriod = String($('#userPeriodFilter').data('default') || '');
            const hasFilter = String($('#userPeriodFilter').val()) !== defaultPeriod
                || $('#userRoleFilter').val() !== ''
                || $('#userProdiFilter').val() !== ''
                || $('#userStatusFilter').val() !== '';
            $('#btnResetUserFilter').toggleClass('d-none', !hasFilter);
        }

        $('#userPeriodFilter').on('change', function() {
            updatePeriodDisplay();
            syncUserResetBtn();
            table.draw();
        });

        $('#userRoleFilter, #userProdiFilter, #userStatusFilter').on('change', function() {
            syncUserResetBtn();
            table.draw();
        });

        $('#btnResetUserFilter').on('click', function() {
            const defaultPeriod = String($('#userPeriodFilter').data('default') || '');
            $('#userPeriodFilter').val(defaultPeriod);
            $('#userRoleFilter, #userProdiFilter, #userStatusFilter').val('');
            updatePeriodDisplay();
            syncUserResetBtn();
            table.draw();
        });

        const addModal = document.getElementById('addUserModal');
        if (addModal) {
            const nikInput = addModal.querySelector('input[name="id"]');
            const roleSelect = document.getElementById('addUserRoleSelect');
            const pwdInput = document.getElementById('addUserPassword');
            const pwdConfirmInput = document.getElementById('addUserPasswordConfirm');
            const pwdHint = document.getElementById('addUserDosenPwdHint');
            let pwdManuallyEdited = false;

            function syncDosenDefaultPassword() {
                if (!nikInput || !roleSelect || !pwdInput || !pwdConfirmInput) return;
                const roleName = roleSelect.options[roleSelect.selectedIndex]?.dataset?.roleName || '';
                const isDosen = roleName === 'Dosen';
                if (pwdHint) {
                    pwdHint.classList.toggle('d-none', !isDosen);
                }
                if (isDosen && !pwdManuallyEdited) {
                    const nik = (nikInput.value || '').trim();
                    let doubled = '';
                    if (nik !== '') {
                        doubled = nik + nik;
                    }
                    pwdInput.value = doubled;
                    pwdConfirmInput.value = doubled;
                }
            }

            if (pwdInput) {
                pwdInput.addEventListener('input', function() { pwdManuallyEdited = this.value !== ''; });
            }
            if (nikInput) {
                nikInput.addEventListener('input', syncDosenDefaultPassword);
            }
            if (roleSelect) {
                roleSelect.addEventListener('change', function() {
                    pwdManuallyEdited = false;
                    syncDosenDefaultPassword();
                });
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
