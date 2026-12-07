@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="mb-4">
            <h1 class="h3 fw-bold mb-1">Form Pengajuan Peminjaman Ruangan</h1>
        </div>

        <form method="post" action="{{ route('bookings.store') }}" id="bookingForm" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="type" value="new">

            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3">
                    <h2 class="h5 fw-bold mb-0">1. Data Peminjam & Acara</h2>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Nama Peminjam / Penanggung Jawab / Instansi (PIC) <span class="text-danger">*</span></label>
                            <input class="form-control @error('pic_name') is-invalid @enderror" name="pic_name" maxlength="70" value="{{ old('pic_name', old('requester_name', auth()->user()->name)) }}" placeholder="Contoh: Valentino Hose / Himpunan IF" required>
                            @error('pic_name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Nomor Telepon / WhatsApp PIC <span class="text-danger">*</span></label>
                            <input class="form-control @error('pic_phone') is-invalid @enderror" name="pic_phone" maxlength="15" value="{{ old('pic_phone', auth()->user()->phone) }}" placeholder="08xxxxxxxxxx" required>
                            @error('pic_phone')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Tujuan Kegiatan <span class="text-danger">*</span></label>
                            <textarea class="form-control @error('purpose') is-invalid @enderror" name="purpose" maxlength="255" rows="3" placeholder="Jelaskan agenda dan tujuan peminjaman laboratorium..." required>{{ old('purpose') }}</textarea>
                            @error('purpose')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h2 class="h5 fw-bold mb-0">2. Berkas Pendukung Kegiatan <span class="badge text-bg-light border text-secondary fw-normal fs-6">Opsional</span></h2>
                </div>
                <div class="card-body">
                    <div class="mb-2">
                        <label class="form-label fw-semibold" for="attachments">
                            Unggah Surat Izin / Poster Acara / Dokumen Kegiatan
                        </label>
                        <input class="form-control @error('attachment') is-invalid @enderror @error('attachments') is-invalid @enderror @error('attachments.*') is-invalid @enderror" type="file" name="attachment" id="attachments" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                        <div id="fileListPreview" class="mt-2"></div>
                        <div class="form-text mt-2">
                            <strong>Sifatnya opsional</strong> (tidak wajib diisi). Apabila kegiatan membutuhkan berkas persyaratan (seperti surat permohonan/pengantar izin dekanat/himpunan atau poster seminar/lomba), Anda dapat mengunggahnya di sini.<br>
                            <span class="text-secondary">Format yang diperbolehkan: <strong>PDF, JPG, JPEG, PNG, DOC, DOCX</strong>. Maksimal <strong>1 berkas</strong> dengan ukuran maksimal <strong>2 MB</strong>.</span>
                        </div>
                    </div>
                </div>
            </div>

            @php
                $isInternalUser = auth()->user()->isInternal();
                if ($isInternalUser) {
                    $minDateObj = now()->startOfDay();
                } else {
                    $minDateObj = now()->startOfDay()->addDays(2);
                }
                $minDateStr = $minDateObj->toDateString();
                $minDateLabel = $minDateObj->translatedFormat('l, d F Y');
            @endphp

            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h2 class="h5 fw-bold mb-0">3. Pemilihan Ruangan & Waktu (Senin s/d Sabtu)</h2>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddSlot">+ Tambah Ruangan Lain</button>
                </div>
                <div class="card-body">
                    <div id="slotsContainer">
                        @php
                            $initialSlots = old('slots');
                            if (!is_array($initialSlots) || empty($initialSlots)) {
                                $reqSlots = request('slots');
                                if (is_array($reqSlots) && !empty($reqSlots)) {
                                    $initialSlots = array_values($reqSlots);
                                } else {
                                    $initialSlots = [[
                                        'room_id' => request('room_id', ''),
                                        'date'    => request('date', ''),
                                        'start'   => request('start', ''),
                                        'end'     => request('end', ''),
                                    ]];
                                }
                            } else {
                                $initialSlots = array_values($initialSlots);
                            }
                        @endphp
                        @foreach($initialSlots as $idx => $slotData)
                            @php
                                $selRoom = (string) ($slotData['room_id'] ?? '');
                                $selDate = (string) ($slotData['date'] ?? '');
                                $selStart = (string) ($slotData['start'] ?? '');
                                $selEnd = (string) ($slotData['end'] ?? '');
                            @endphp
                            <div class="border rounded p-3 mb-3 slot-item bg-light" data-index="{{ $idx }}">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h3 class="h6 fw-bold mb-0 text-primary slot-title">Ruangan #{{ $idx + 1 }}</h3>
                                    @php
                                        if (count($initialSlots) > 1) {
                                            $removeBtnStyle = 'display: inline-block;';
                                        } else {
                                            $removeBtnStyle = 'display: none;';
                                        }
                                    @endphp
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-remove-slot" style="{{ $removeBtnStyle }}">Hapus</button>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Ruangan Laboratorium <span class="text-danger">*</span></label>
                                        <select class="form-select room-select" name="slots[{{ $idx }}][room_id]" required>
                                            <option value="">Pilih Ruangan</option>
                                            @foreach($rooms as $room)
                                                <option value="{{ $room->id }}" data-code="{{ $room->labelWithCapacity() }}" @selected($selRoom === $room->id)>{{ $room->labelWithCapacity() }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Hari & Tanggal (Senin - Sabtu) <span class="text-danger">*</span></label>
                                        <input class="form-control date-input" type="date" name="slots[{{ $idx }}][date]" value="{{ $selDate }}" min="{{ $minDateStr }}" required>
                                        <div class="form-text small text-muted">
                                            <i class="bi bi-info-circle me-1"></i>
                                            @if($isInternalUser)
                                                Internal: dapat mengajukan mulai hari ini (Senin - Sabtu).
                                            @else
                                                Paling cepat <strong>{{ $minDateLabel }}</strong> (minimal H-2).
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label fw-semibold">Jam Mulai <span class="text-danger">*</span></label>
                                        <select class="form-select start-time-select" name="slots[{{ $idx }}][start]" data-preselect="{{ $selStart }}" required>
                                            <option value="">Pilih Jam</option>
                                            @for($h = 7; $h <= 21; $h++)
                                                @php $hStr = str_pad($h, 2, '0', STR_PAD_LEFT); @endphp
                                                <option value="{{ $hStr }}:00" @selected($selStart === "{$hStr}:00")>{{ $hStr }}:00</option>
                                                <option value="{{ $hStr }}:30" @selected($selStart === "{$hStr}:30")>{{ $hStr }}:30</option>
                                            @endfor
                                            <option value="22:00" @selected($selStart === "22:00")>22:00</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label fw-semibold">Jam Selesai <span class="text-danger">*</span></label>
                                        <select class="form-select end-time-select" name="slots[{{ $idx }}][end]" data-preselect="{{ $selEnd }}" required>
                                            <option value="">Pilih Jam</option>
                                            @for($h = 7; $h <= 21; $h++)
                                                @php $hStr = str_pad($h, 2, '0', STR_PAD_LEFT); @endphp
                                                <option value="{{ $hStr }}:00" @selected($selEnd === "{$hStr}:00")>{{ $hStr }}:00</option>
                                                <option value="{{ $hStr }}:30" @selected($selEnd === "{$hStr}:30")>{{ $hStr }}:30</option>
                                            @endfor
                                            <option value="22:00" @selected($selEnd === "22:00")>22:00</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="availability-alert mt-2" style="display: none;"></div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4" id="previewSection">
                <div class="card-header bg-white py-3">
                    <h2 class="h5 fw-bold mb-0">4. Pratinjau Jadwal Sebelum Diajukan</h2>
                </div>
                <div class="card-body">
                    <p class="text-secondary small mb-3">Berikut adalah pratinjau tabel jadwal peminjaman yang akan Anda ajukan. Status ketersediaan akan langsung diperiksa secara otomatis.</p>
                    <div id="previewTablesContainer">
                        <div class="text-muted text-center py-3 preview-placeholder">
                            Pilih ruangan, tanggal, dan jam peminjaman di atas untuk menampilkan status ketersediaan pada tabel pratinjau.
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-5">
                <div class="card-body p-4 text-center">
                    <button type="submit" class="btn btn-primary btn-lg px-5" id="btnSubmit">Kirim Pengajuan Peminjaman</button>
                </div>
            </div>
        </form>
    </div>
</div>

@push('scripts')
@include('partials.booking-slot-helpers')
<script>
let hasConflict = false;
const isInternalUser = @json($isInternalUser);
const minDateStr = @json($minDateStr);
const minDateLabel = @json($minDateLabel);
const todayStr = @json(now()->toDateString());
const currentTimeStr = @json(now()->format('H:i'));

function updateSlotTitles() {
    window.syncBookingSlotRows('Ruangan #', updatePreviews);
}

async function loadAvailability(slotItem) {
    const roomSelect = slotItem.querySelector('.room-select');
    const dateInput = slotItem.querySelector('.date-input');
    const alertBox = slotItem.querySelector('.availability-alert');

    const roomId = roomSelect.value;
    const dateVal = dateInput.value;

    const isDateValid = window.validateBookingSlotDate(slotItem, dateVal, isInternalUser, minDateStr, minDateLabel, false);
    if (!isDateValid) {
        updatePreviews();
        return;
    }

    if (!roomId) {
        alertBox.style.display = 'none';
        updatePreviews();
        return;
    }

    try {
        const response = await fetch(`{{ route('availability') }}?room_id=${roomId}&date=${dateVal}`);
        const data = await response.json();

        slotItem.dataset.unavailable = JSON.stringify(data.unavailable || []);
        slotItem.dataset.pending = JSON.stringify(data.pending || []);
        alertBox.style.display = 'none';
        updatePreviews();
    } catch (err) {
        alertBox.className = 'alert alert-danger p-2 small mt-2';
        alertBox.textContent = 'Gagal memeriksa ketersediaan ruangan.';
        alertBox.style.display = 'block';
    }
}

function updatePreviews() {
    const container = document.getElementById('previewTablesContainer');
    const items = document.querySelectorAll('.slot-item');
    const btnSubmit = document.getElementById('btnSubmit');

    let hasCompleteSlot = false;
    let tablesHtml = '';
    let globalConflictFound = false;

    const collectedSlots = [];

    items.forEach(function (item, index) {
        const roomSelect = item.querySelector('.room-select');
        const dateInput = item.querySelector('.date-input');
        const startSelect = item.querySelector('.start-time-select');
        const endSelect = item.querySelector('.end-time-select');

        const roomId = roomSelect.value;
        const selectedOpt = roomSelect.options[roomSelect.selectedIndex];
        let roomCode = '';
        if (selectedOpt) {
            roomCode = selectedOpt.dataset.code || selectedOpt.text || '';
        }
        const dateVal = dateInput.value;
        const startTime = startSelect.value;
        const endTime = endSelect.value;

        if (dateVal) {
            const checkDateObj = new Date(dateVal + 'T00:00:00');
            if (dateVal < minDateStr || checkDateObj.getDay() === 0) {
                globalConflictFound = true;
            }
        }

        if (roomId && dateVal && startTime && endTime) {
            hasCompleteSlot = true;
            const unavailable = JSON.parse(item.dataset.unavailable || '[]');
            const pending = JSON.parse(item.dataset.pending || '[]');

            let isBentrok = false;
            let conflictMsg = '';
            let isPendingQueue = false;
            let pendingMsg = '';

            if (dateVal < minDateStr) {
                isBentrok = true;
                if (isInternalUser) {
                    conflictMsg = 'Tanggal peminjaman tidak boleh di masa lalu.';
                } else {
                    conflictMsg = 'Waktu peminjaman minimal H-2. Paling cepat adalah ' + minDateLabel + '.';
                }
            } else if (isInternalUser && dateVal === todayStr && endTime <= currentTimeStr) {
                isBentrok = true;
                conflictMsg = 'Waktu selesai peminjaman pada hari ini sudah terlewat.';
            }

            if (!isBentrok && startTime >= endTime) {
                isBentrok = true;
                conflictMsg = 'Jam Selesai harus lebih besar dari Jam Mulai.';
            }

            if (!isBentrok) {
                const dateObj = new Date(dateVal + 'T00:00:00');
                if (dateObj.getDay() === 0) {
                    isBentrok = true;
                    conflictMsg = 'Laboratorium tutup pada hari Minggu.';
                }
            }

            if (!isBentrok) {
                const overlaps = unavailable.filter(function (u) {
                    return startTime < u.end && endTime > u.start;
                });
                if (overlaps.length > 0) {
                    isBentrok = true;
                    const details = overlaps.map(function (o) {
                        let extraNote = '';
                        if (o.notes) {
                            extraNote = ' (' + o.notes + ')';
                        }
                        return o.start + '-' + o.end + extraNote;
                    }).join(', ');
                    conflictMsg = 'Bentrok dengan jadwal yang sudah ada: ' + details + '.';
                }
            }

            if (!isBentrok) {
                for (const prev of collectedSlots) {
                    if (prev.roomId === roomId && prev.dateVal === dateVal) {
                        if (startTime < prev.endTime && endTime > prev.startTime) {
                            isBentrok = true;
                            conflictMsg = 'Bentrok dengan pilihan Ruangan #' + (prev.index + 1) + ' (' + prev.startTime + '-' + prev.endTime + ') pada formulir ini.';
                            break;
                        }
                    }
                }
            }

            if (!isBentrok) {
                const pOverlaps = pending.filter(function (p) {
                    return startTime < p.end && endTime > p.start;
                });
                if (pOverlaps.length > 0) {
                    isPendingQueue = true;
                    pendingMsg = 'Bersinggungan dengan antrian pengajuan lain yang sedang menunggu persetujuan (akan masuk urutan berikutnya).';
                }
            }

            if (isBentrok) {
                globalConflictFound = true;
            }

            collectedSlots.push({ index: index, roomId: roomId, dateVal: dateVal, startTime: startTime, endTime: endTime });

            let badgeHtml = '';
            let statusNote = '';
            let cardBorderClass = '';
            let cardHeaderClass = 'bg-primary text-white';
            let conflictBadgeHtml = '';

            if (isBentrok) {
                badgeHtml = '<span class="badge text-bg-danger fs-6">Jadwal Bentrok</span>';
                statusNote = '<div class="text-danger small mt-1 fw-semibold"><i class="bi bi-x-circle me-1"></i>' + conflictMsg + '</div>';
                cardBorderClass = 'border-danger';
                cardHeaderClass = 'bg-danger text-white';
                conflictBadgeHtml = '<span class="badge bg-light text-danger fw-bold">JADWAL BENTROK</span>';
            } else if (isPendingQueue) {
                badgeHtml = '<span class="badge text-bg-warning text-dark fs-6">Antrian Pengajuan</span>';
                statusNote = '<div class="text-secondary small mt-1"><i class="bi bi-info-circle me-1"></i>' + pendingMsg + '</div>';
            } else {
                badgeHtml = '<span class="badge text-bg-success fs-6">Siap Diajukan</span>';
                statusNote = '<div class="text-success small mt-1"><i class="bi bi-check-circle me-1"></i>Jadwal dan ruangan tersedia</div>';
            }

            tablesHtml += `
                <div class="card mb-3 border ${cardBorderClass}">
                    <div class="card-header ${cardHeaderClass} py-2 fw-semibold d-flex justify-content-between align-items-center">
                        <span>Peminjaman Ruangan #${index + 1}: ${roomCode} (${startTime} - ${endTime})</span>
                        ${conflictBadgeHtml}
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-bordered table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Laboratorium</th>
                                    <th>Tanggal</th>
                                    <th>Waktu Mulai</th>
                                    <th>Waktu Selesai</th>
                                    <th>Status Ketersediaan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="fw-bold">${roomCode}</td>
                                    <td>${dateVal}</td>
                                    <td>${startTime}</td>
                                    <td>${endTime}</td>
                                    <td>
                                        ${badgeHtml}
                                        ${statusNote}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        }
    });

    hasConflict = globalConflictFound;

    if (hasCompleteSlot) {
        container.innerHTML = tablesHtml;
    } else {
        container.innerHTML = '<div class="text-muted text-center py-3 preview-placeholder">Pilih ruangan, tanggal, dan jam peminjaman di atas untuk menampilkan status ketersediaan pada tabel pratinjau.</div>';
    }

    if (hasConflict) {
        btnSubmit.disabled = true;
    } else {
        btnSubmit.disabled = false;
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const bookingForm = document.getElementById('bookingForm');
    const attachmentsInput = document.getElementById('attachments');
    const previewBox = document.getElementById('fileListPreview');

    if (attachmentsInput && previewBox) {
        attachmentsInput.addEventListener('change', function() {
            if (!this.files || this.files.length === 0) {
                previewBox.innerHTML = '';
                return;
            }
            const f = this.files[0];
            const sizeMb = (f.size / (1024 * 1024)).toFixed(2);
            if (f.size > 2 * 1024 * 1024) {
                previewBox.innerHTML = '<div class="alert alert-danger py-2 px-3 mb-0 small">Ukuran berkas <strong>' + f.name + '</strong> (' + sizeMb + ' MB) melebihi batas maksimal <strong>2 MB</strong>.</div>';
                this.value = '';
                return;
            }
            previewBox.innerHTML = '<div class="alert alert-secondary py-2 px-3 mb-0 small"><strong>Berkas dipilih:</strong> ' + f.name + ' <span class="text-muted">(' + sizeMb + ' MB)</span></div>';
        });
    }

    try {
        sessionStorage.removeItem('lab_frozen_drag_slots_v1');
    } catch (e) {}

    if (bookingForm) {
        bookingForm.addEventListener('submit', function (e) {
            if (hasConflict) {
                e.preventDefault();
                if (typeof window.showAppToast === 'function') {
                    window.showAppToast('Terdapat jadwal yang bentrok atau tidak valid! Silakan sesuaikan jam atau ruangan sebelum mengirim pengajuan.', 'danger');
                }
                return false;
            }
        });
    }

    const container = document.getElementById('slotsContainer');
    const btnAdd = document.getElementById('btnAddSlot');

    btnAdd.addEventListener('click', function () {
        const firstSlot = container.querySelector('.slot-item');
        const clone = firstSlot.cloneNode(true);

        const rSel = clone.querySelector('.room-select');
        const dInp = clone.querySelector('.date-input');
        const sSel = clone.querySelector('.start-time-select');
        const eSel = clone.querySelector('.end-time-select');

        [rSel, sSel, eSel].forEach(function (sel) {
            if (!sel) return;
            sel.disabled = false;
            sel.querySelectorAll('option[selected]').forEach(function (opt) { opt.removeAttribute('selected'); });
            sel.value = '';
            sel.removeAttribute('data-preselect');
        });
        if (dInp) {
            dInp.disabled = false;
            dInp.value = '';
            dInp.removeAttribute('value');
        }

        clone.querySelector('.availability-alert').style.display = 'none';
        clone.querySelector('.availability-alert').innerHTML = '';
        delete clone.dataset.unavailable;
        delete clone.dataset.pending;

        container.appendChild(clone);
        updateSlotTitles();
    });

    window.bindBookingSlotRemoveHandler(container, 'Ruangan #', updatePreviews);

    container.addEventListener('change', (e) => {
        const item = e.target.closest('.slot-item');
        if (e.target.classList.contains('room-select') || e.target.classList.contains('date-input')) {
            loadAvailability(item);
        } else if (e.target.classList.contains('start-time-select') || e.target.classList.contains('end-time-select')) {
            updatePreviews();
        }
    });

    document.querySelectorAll('.slot-item').forEach(item => {
        const hasRoom = Boolean(item.querySelector('.room-select').value);
        const hasDate = Boolean(item.querySelector('.date-input').value);
        if (hasRoom || hasDate) {
            loadAvailability(item);
        }
    });
});
</script>
@endpush
@endsection
