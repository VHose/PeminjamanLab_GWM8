@if(auth()->check() && !auth()->user()->isInternal())
    @if(!auth()->user()->hasVerifiedEmail())
        <div class="alert alert-warning d-flex align-items-center justify-content-between mb-4 shadow-sm" role="alert">
            <div>
                <strong>Email Belum Terverifikasi:</strong> Silakan verifikasi alamat email Anda agar dapat mengajukan peminjaman laboratorium.
            </div>
            <a href="{{ route('verification.notice') }}" class="btn btn-sm btn-warning text-dark fw-semibold text-nowrap ms-3">Verifikasi Sekarang</a>
        </div>
    @elseif(auth()->user()->status === 'pending' || !auth()->user()->is_active)
        <div class="alert alert-secondary d-flex align-items-center mb-4 shadow-sm" role="alert">
            <div>
                @if(!empty($compact))
                    <strong>Pendaftaran Menunggu Persetujuan:</strong> Akun Anda telah terverifikasi email dan sedang menunggu persetujuan Kepala Lab / Staf Lab.
                @else
                    <strong>Pendaftaran Menunggu Persetujuan:</strong> Akun Anda telah terverifikasi email dan saat ini sedang menunggu persetujuan (approval) oleh Kepala Lab / Staf Lab. Tombol pengajuan peminjaman akan otomatis aktif setelah akun Anda disetujui.
                @endif
            </div>
        </div>
    @elseif(auth()->user()->status === 'rejected')
        <div class="alert alert-danger d-flex align-items-center mb-4 shadow-sm" role="alert">
            <div>
                @if(!empty($compact))
                    <strong>Akun Tidak Disetujui:</strong> Pendaftaran akun visitor Anda tidak disetujui oleh pengelola laboratorium.
                @else
                    <strong>Akun Tidak Disetujui:</strong> Pendaftaran akun visitor Anda tidak disetujui oleh pengelola laboratorium. Silakan hubungi Staf Lab atau Kepala Lab.
                @endif
            </div>
        </div>
    @endif
@endif
