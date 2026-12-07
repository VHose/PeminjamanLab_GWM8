@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Import Jadwal Perkuliahan Laboratorium</h1>
            </div>
            <a href="{{ route('home') }}" class="btn btn-outline-secondary btn-sm">Lihat Jadwal</a>
        </div>

        @php
            $hasSessionError = session('error') !== null;
            $hasSessionSuccess = session('success') !== null;
            $hasResultAlert = $hasSessionSuccess || $hasSessionError;
            if ($hasSessionError) {
                $alertColorClass = 'alert-danger';
                $alertTitleText = 'Import Jadwal Gagal';
            } else {
                $alertColorClass = 'alert-success';
                $alertTitleText = 'Import Jadwal Selesai!';
            }
        @endphp
        <div id="importResultAlert"
             class="alert {{ $alertColorClass }} alert-dismissible fade show shadow-sm mb-4 @if(!$hasResultAlert) d-none @endif"
             role="alert">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="fw-bold mb-1" id="importResultTitle">
                        {{ $alertTitleText }}
                    </div>
                    <div id="importResultMessage">{{ session('error') ?? session('success') }}</div>
                    <div class="small text-muted mt-1 @if(!$hasResultAlert) d-none @endif" id="importResultTime">
                        Selesai diproses pukul {{ now()->format('d/m/Y H:i:s') }} WIB
                    </div>
                    <div class="mt-2 d-flex flex-wrap gap-2 @if(!$hasSessionSuccess) d-none @endif" id="importResultActions">
                        <a href="{{ route('home') }}" class="btn btn-sm btn-success">Lihat Jadwal Lab</a>
                        <a href="{{ route('sections.index') }}" class="btn btn-sm btn-outline-success">Lihat Jadwal Kelas Reguler</a>
                    </div>
                </div>
                <button type="button" class="btn-close" id="btnCloseImportAlert" aria-label="Tutup"></button>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <form id="formImportSchedule" method="post" action="{{ route('admin.schedules.import.store') }}" enctype="multipart/form-data">
                    @csrf

                    <div class="mb-4">
                        <label class="form-label fw-semibold">1. Pilih Periode Semester Sasaran <span class="text-danger">*</span></label>
                        <select name="period_id" class="form-select @error('period_id') is-invalid @enderror" required>
                            @foreach($allPeriods as $p)
                                <option value="{{ $p->id }}" @selected(old('period_id', $activePeriod?->id) == $p->id)>
                                    {{ $p->name }} @if($p->is_active) (Semester Aktif) @endif
                                </option>
                            @endforeach
                        </select>
                        @error('period_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text small">Jadwal yang diimport akan dihubungkan ke periode semester yang Anda pilih.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold">2. Pilih File Excel / CSV Jadwal <span class="text-danger">*</span></label>
                        <input type="file" name="file" class="form-control @error('file') is-invalid @enderror" accept=".xlsx,.xls,.csv" required>
                        @error('file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text mt-2">
                            Mendukung file format: <strong>.xlsx, .xls, .csv</strong> (Maksimal 10 MB).
                        </div>
                    </div>

                    <div class="p-3 bg-light border rounded mb-4">
                        <div class="fw-bold text-dark mb-1">Format Kolom File Excel:</div>
                        <div class="small text-secondary">
                            Sistem secara otomatis membaca kolom dengan header: 
                            <strong class="text-dark">Kode MK, Mata Kuliah, NIK, Dosen, Kode Kelas, Hari, Jam Awal, Jam Akhir, Ruang</strong>.<br>
                            Baris jadwal di luar 13 Lab GWM Lt. 8 (misal ruang kelas teori umum) akan dilewati secara otomatis dan aman.
                        </div>
                    </div>

                    <div id="progressContainer" class="d-none mb-4 p-3 bg-light rounded border">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small fw-bold text-primary" id="progressStatusText">Mengunggah file...</span>
                            <span class="small fw-bold text-secondary" id="progressPercentage">0%</span>
                        </div>
                        <div class="progress" style="height: 12px;">
                            <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                        <div class="small text-muted mt-2 fst-italic" id="progressDetailText">
                            Mohon tunggu, file sedang dikirim ke peladen...
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-3">
                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold" id="btnSubmitImport">
                            <span id="btnText">Import Jadwal</span>
                            <span id="btnLoading" class="d-none">
                                <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                                Memproses File...
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('formImportSchedule');
        const btn = document.getElementById('btnSubmitImport');
        const btnText = document.getElementById('btnText');
        const btnLoading = document.getElementById('btnLoading');
        const progressContainer = document.getElementById('progressContainer');
        const progressBar = document.getElementById('progressBar');
        const progressStatusText = document.getElementById('progressStatusText');
        const progressPercentage = document.getElementById('progressPercentage');
        const progressDetailText = document.getElementById('progressDetailText');

        const resultAlert = document.getElementById('importResultAlert');
        const resultTitle = document.getElementById('importResultTitle');
        const resultMessage = document.getElementById('importResultMessage');
        const resultTime = document.getElementById('importResultTime');
        const resultActions = document.getElementById('importResultActions');
        const btnCloseAlert = document.getElementById('btnCloseImportAlert');
        const defaultPageTitle = document.title;

        function resetButtonState() {
            btn.disabled = false;
            btnText.classList.remove('d-none');
            btnLoading.classList.add('d-none');
        }

        function showResultBanner(isSuccess, titleText, messageText, timeText) {
            if (!resultAlert) return;
            resultAlert.classList.remove('d-none', 'alert-success', 'alert-danger');
            if (isSuccess) {
                resultAlert.classList.add('alert-success');
            } else {
                resultAlert.classList.add('alert-danger');
            }
            resultTitle.textContent = titleText;
            resultMessage.textContent = messageText;

            if (timeText) {
                resultTime.textContent = 'Selesai diproses pada ' + timeText;
                resultTime.classList.remove('d-none');
            } else {
                resultTime.textContent = '';
                resultTime.classList.add('d-none');
            }

            if (resultActions) {
                resultActions.classList.toggle('d-none', !isSuccess);
            }
            resultAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        if (btnCloseAlert && resultAlert) {
            btnCloseAlert.addEventListener('click', function() {
                resultAlert.classList.add('d-none');
            });
        }

        if (!form) {
            return;
        }

        form.addEventListener('submit', function(e) {
            e.preventDefault();

            const fileInput = form.querySelector('input[type="file"]');
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                if (typeof window.showAppToast === 'function') {
                    window.showAppToast('Silakan pilih file Excel / CSV terlebih dahulu.', 'warning');
                }
                return;
            }

            if (resultAlert) {
                resultAlert.classList.add('d-none');
            }

            btn.disabled = true;
            btnText.classList.add('d-none');
            btnLoading.classList.remove('d-none');

            progressContainer.classList.remove('d-none');
            progressBar.classList.remove('bg-success', 'bg-danger');
            progressBar.classList.add('progress-bar-animated', 'bg-primary');
            progressBar.style.width = '0%';
            progressBar.setAttribute('aria-valuenow', '0');
            progressPercentage.textContent = '0%';
            progressStatusText.className = 'small fw-bold text-primary';
            progressStatusText.textContent = 'Mengunggah file...';
            progressDetailText.textContent = 'Mohon tunggu, file sedang dikirim ke server...';
            document.title = 'Mengimport Jadwal... - ' + defaultPageTitle;

            const formData = new FormData(form);
            const xhr = new XMLHttpRequest();
            let progressInterval = null;

            function stopProgressInterval() {
                if (progressInterval !== null) {
                    clearInterval(progressInterval);
                    progressInterval = null;
                }
            }

            xhr.open('POST', form.action, true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('Accept', 'application/json');

            xhr.upload.onprogress = function(event) {
                if (event.lengthComputable) {
                    const percent = Math.round((event.loaded / event.total) * 60);
                    progressBar.style.width = percent + '%';
                    progressBar.setAttribute('aria-valuenow', String(percent));
                    progressPercentage.textContent = percent + '%';
                }
            };

            xhr.upload.onload = function() {
                progressStatusText.textContent = 'Menguraikan Excel & Generate Sesi Mingguan...';
                progressDetailText.textContent = 'Menyimpan jadwal induk dan menghitung kalender semester. Proses ini mungkin memakan beberapa detik...';
                progressBar.style.width = '75%';
                progressBar.setAttribute('aria-valuenow', '75');
                progressPercentage.textContent = '75%';

                let currentPercent = 75;
                progressInterval = setInterval(function() {
                    if (currentPercent < 95) {
                        currentPercent += 2;
                        progressBar.style.width = currentPercent + '%';
                        progressBar.setAttribute('aria-valuenow', String(currentPercent));
                        progressPercentage.textContent = currentPercent + '%';
                    }
                }, 600);
            };

            xhr.onerror = function() {
                stopProgressInterval();
                resetButtonState();
                progressBar.classList.remove('progress-bar-animated', 'bg-primary');
                progressBar.classList.add('bg-danger');
                progressStatusText.className = 'small fw-bold text-danger';
                progressStatusText.textContent = 'Koneksi Terputus';
                progressDetailText.textContent = 'Gagal terhubung ke server saat mengunggah file.';
                document.title = '[Gagal] ' + defaultPageTitle;
                showResultBanner(false, 'Import Jadwal Gagal', 'Koneksi ke server terputus saat mengimport jadwal. Silakan coba lagi.');
                if (typeof window.showAppToast === 'function') {
                    window.showAppToast('Gagal terhubung ke server saat mengimport jadwal.', 'danger', 0);
                }
            };

            xhr.onloadend = function() {
                stopProgressInterval();
            };

            xhr.onreadystatechange = function() {
                if (xhr.readyState !== XMLHttpRequest.DONE || xhr.status === 0) {
                    return;
                }

                stopProgressInterval();
                resetButtonState();
                progressBar.style.width = '100%';
                progressBar.setAttribute('aria-valuenow', '100');
                progressPercentage.textContent = '100%';
                progressBar.classList.remove('progress-bar-animated', 'bg-primary');

                let payload = {};
                try {
                    payload = JSON.parse(xhr.responseText || '{}');
                } catch (err) {
                    payload = {};
                }

                if (xhr.status >= 200 && xhr.status < 300 && payload.status !== 'error') {
                    const msg = payload.message || 'Jadwal berhasil diimport dan sesi mingguan berhasil digenerate otomatis.';
                    progressBar.classList.add('bg-success');
                    progressStatusText.className = 'small fw-bold text-success';
                    progressStatusText.textContent = 'Import Jadwal Selesai!';
                    let timeSuffix = '';
                    if (payload.completed_at) {
                        timeSuffix = ' (' + payload.completed_at + ')';
                    }
                    progressDetailText.textContent = msg + timeSuffix;

                    fileInput.value = '';
                    document.title = '[Selesai] ' + defaultPageTitle;
                    showResultBanner(true, 'Import Jadwal Berhasil Diselesaikan!', msg, payload.completed_at || '');

                    if (typeof window.showAppToast === 'function') {
                        window.showAppToast(msg, 'success', 0);
                    }
                } else {
                    let errorMsg = payload.message || 'Terjadi kesalahan saat mengimport file. Silakan periksa format file Anda.';
                    if (payload.errors && typeof payload.errors === 'object') {
                        const firstKey = Object.keys(payload.errors)[0];
                        if (firstKey && Array.isArray(payload.errors[firstKey]) && payload.errors[firstKey].length > 0) {
                            errorMsg = payload.errors[firstKey][0];
                        }
                    }

                    progressBar.classList.add('bg-danger');
                    progressStatusText.className = 'small fw-bold text-danger';
                    progressStatusText.textContent = 'Import Gagal';
                    progressDetailText.textContent = errorMsg;
                    document.title = '[Gagal] ' + defaultPageTitle;
                    showResultBanner(false, 'Import Jadwal Gagal', errorMsg, payload.completed_at || '');

                    if (typeof window.showAppToast === 'function') {
                        window.showAppToast('Gagal import jadwal: ' + errorMsg, 'danger', 0);
                    }
                }
            };

            xhr.send(formData);
        });
    });
</script>
@endpush
