@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Pengajuan Perubahan Jadwal / Ruangan</h1>
                <p class="text-secondary mb-0">Mengajukan perubahan untuk peminjaman sebelumnya (#{{ $booking->id }} - {{ $booking->purpose }}).</p>
            </div>
            <a class="btn btn-outline-secondary" href="{{ route('bookings.index') }}">Kembali</a>
        </div>

        <div class="card mb-4 border">
            <div class="card-header bg-light py-2 fw-semibold">
                Jadwal Peminjaman Saat Ini (Akan Digantikan jika Perubahan Disetujui)
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Ruangan</th>
                            <th>Tanggal</th>
                            <th>Waktu</th>
                            <th>Status Saat Ini</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($booking->details as $rb)
                            @php
                                if ($rb->room) {
                                    $rbRoomLabel = $rb->room->labelWithCapacity();
                                } else {
                                    $rbRoomLabel = $rb->room_id ?? '-';
                                }
                            @endphp
                            <tr>
                                <td class="fw-bold">{{ $rbRoomLabel }}</td>
                                <td>{{ $rb->start_datetime->format('d/m/Y') }}</td>
                                <td>{{ $rb->start_datetime->format('H:i') }} - {{ $rb->end_datetime->format('H:i') }}</td>
                                <td><span class="badge text-bg-success">Disetujui</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <form method="post" action="{{ route('bookings.store') }}" id="changeForm">
            @csrf
            <input type="hidden" name="type" value="change">
            <input type="hidden" name="parent_booking_id" value="{{ $booking->id }}">

            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3">
                    <h2 class="h5 fw-bold mb-0">1. Data Peminjam & Alasan Perubahan</h2>
                </div>
                <div class="card-body">
                    @php
                        $picNameDefault = $booking->pic_name;
                        if (!$picNameDefault) {
                            $picNameDefault = $booking->requester_name;
                        }
                        if (!$picNameDefault && $booking->user) {
                            $picNameDefault = $booking->user->name;
                        }
                        $picPhoneDefault = $booking->pic_phone;
                        if (!$picPhoneDefault && $booking->user) {
                            $picPhoneDefault = $booking->user->phone;
                        }
                    @endphp
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Nama Peminjam / Penanggung Jawab <span class="text-danger">*</span></label>
                            <input class="form-control" name="pic_name" maxlength="70" value="{{ old('pic_name', $picNameDefault ?? '') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Kontak PIC (Telepon / WA) <span class="text-danger">*</span></label>
                            <input class="form-control" name="pic_phone" maxlength="15" value="{{ old('pic_phone', $picPhoneDefault ?? '') }}" placeholder="08xxxxxxxxxx" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Tujuan Kegiatan <span class="text-danger">*</span></label>
                            <textarea class="form-control" name="purpose" rows="2" required>{{ old('purpose', $booking->purpose) }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold text-danger">Alasan Mengubah Jadwal / Ruangan <span class="text-danger">*</span></label>
                            <textarea class="form-control" name="notes" rows="3" placeholder="Wajib diisi: jelaskan alasan mengapa jadwal atau ruangan perlu diubah..." required>{{ old('notes') }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h2 class="h5 fw-bold mb-0">2. Jadwal & Ruangan Pengganti</h2>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddSlot">Tambah Ruangan Lain</button>
                </div>
                <div class="card-body">
                    <div id="slotsContainer">
                        <div class="border rounded p-3 mb-3 slot-item bg-light" data-index="0">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h3 class="h6 fw-bold mb-0 text-primary slot-title">Ruangan Pengganti #1</h3>
                                <button type="button" class="btn btn-sm btn-outline-danger btn-remove-slot" style="display: none;">Hapus</button>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Ruangan Laboratorium <span class="text-danger">*</span></label>
                                    <select class="form-select room-select" name="slots[0][room_id]" required>
                                        <option value="">-- Pilih Ruangan --</option>
                                        @foreach($rooms as $room)
                                            <option value="{{ $room->id }}" data-code="{{ $room->labelWithCapacity() }}">{{ $room->labelWithCapacity() }}</option>
                                        @endforeach
                                    </select>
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
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold">Hari & Tanggal <span class="text-danger">*</span></label>
                                    <input class="form-control date-input" type="date" name="slots[0][date]" min="{{ $minDateStr }}" required>
                                    <div class="form-text small text-muted">
                                        <i class="bi bi-info-circle me-1"></i>
                                        @if($isInternalUser)
                                            Internal: dapat memilih mulai hari ini (Senin - Sabtu).
                                        @else
                                            Paling cepat <strong>{{ $minDateLabel }}</strong> (minimal H-2).
                                        @endif
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label fw-semibold">Jam Mulai <span class="text-danger">*</span></label>
                                    <select class="form-select start-time-select" name="slots[0][start]" required disabled>
                                        <option value="">Pilih Jam</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label fw-semibold">Jam Selesai <span class="text-danger">*</span></label>
                                    <select class="form-select end-time-select" name="slots[0][end]" required disabled>
                                        <option value="">Pilih Jam</option>
                                    </select>
                                </div>
                            </div>
                            <div class="availability-alert mt-2" style="display: none;"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-4" id="previewSection">
                <div class="card-header bg-white py-3">
                    <h2 class="h5 fw-bold mb-0">3. Pratinjau Jadwal Pengganti</h2>
                </div>
                <div class="card-body">
                    <div id="previewTablesContainer">
                        <div class="text-muted text-center py-3 preview-placeholder">
                            Pilih ruangan, tanggal, dan jam pengganti di atas untuk menampilkan pratinjau.
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-5">
                <div class="card-body p-4 text-center">
                    <button type="submit" class="btn btn-warning btn-lg px-5">Kirim Permohonan Perubahan Jadwal</button>
                </div>
            </div>
        </form>
    </div>
</div>

@push('scripts')
@include('partials.booking-slot-helpers')
<script>
const isInternalUser = @json($isInternalUser);
const minDateStr = @json($minDateStr);
const minDateLabel = @json($minDateLabel);
const todayStr = @json(now()->toDateString());
const currentTimeStr = @json(now()->format('H:i'));

const standardSlots = window.buildStandardLabSlots();

function updateSlotTitles() {
    window.syncBookingSlotRows('Ruangan Pengganti #', updatePreviews);
}

async function loadAvailability(slotItem) {
    const roomSelect = slotItem.querySelector('.room-select');
    const dateInput = slotItem.querySelector('.date-input');
    const startSelect = slotItem.querySelector('.start-time-select');
    const endSelect = slotItem.querySelector('.end-time-select');
    const alertBox = slotItem.querySelector('.availability-alert');

    const roomId = roomSelect.value;
    const dateVal = dateInput.value;

    const isDateValid = window.validateBookingSlotDate(slotItem, dateVal, isInternalUser, minDateStr, minDateLabel, true);
    if (!isDateValid) {
        updatePreviews();
        return;
    }

    if (!roomId) {
        startSelect.disabled = true;
        endSelect.disabled = true;
        startSelect.innerHTML = '<option value="">Pilih Jam</option>';
        endSelect.innerHTML = '<option value="">Pilih Jam</option>';
        alertBox.style.display = 'none';
        updatePreviews();
        return;
    }

    try {
        const response = await fetch(`{{ route('availability') }}?room_id=${roomId}&date=${dateVal}`);
        const data = await response.json();

        const unavailable = data.unavailable || [];
        const pending = data.pending || [];

        slotItem.dataset.unavailable = JSON.stringify(unavailable);
        slotItem.dataset.pending = JSON.stringify(pending);

        populateStartTimes(slotItem);
    } catch (err) {
        alertBox.className = 'alert alert-danger p-2 small mt-2';
        alertBox.textContent = 'Gagal memeriksa ketersediaan ruangan.';
        alertBox.style.display = 'block';
    }
}

function isSlotBlocked(slotTime, unavailableList) {
    return unavailableList.some(function (item) {
        return slotTime >= item.start && slotTime < item.end;
    });
}

function populateStartTimes(slotItem) {
    const startSelect = slotItem.querySelector('.start-time-select');
    const endSelect = slotItem.querySelector('.end-time-select');
    const alertBox = slotItem.querySelector('.availability-alert');

    const unavailable = JSON.parse(slotItem.dataset.unavailable || '[]');
    const pending = JSON.parse(slotItem.dataset.pending || '[]');
    const dateVal = slotItem.querySelector('.date-input')?.value || '';

    startSelect.innerHTML = '<option value="">-- Jam Mulai --</option>';
    endSelect.innerHTML = '<option value="">-- Jam Selesai --</option>';
    endSelect.disabled = true;

    let availableCount = 0;
    standardSlots.slice(0, -1).forEach(function (slotTime) {
        if (isInternalUser && dateVal === todayStr && slotTime <= currentTimeStr) {
            return;
        }
        if (!isSlotBlocked(slotTime, unavailable)) {
            const isPendingSlot = pending.some(function (p) {
                return slotTime >= p.start && slotTime < p.end;
            });
            const opt = document.createElement('option');
            opt.value = slotTime;
            if (isPendingSlot) {
                opt.textContent = slotTime + ' (Antrian)';
            } else {
                opt.textContent = slotTime;
            }
            startSelect.appendChild(opt);
            availableCount++;
        }
    });

    if (availableCount === 0) {
        alertBox.className = 'alert alert-warning p-2 small mt-2';
        alertBox.textContent = 'Ruangan ini sudah penuh terisi pada tanggal tersebut.';
        alertBox.style.display = 'block';
        startSelect.disabled = true;
    } else {
        alertBox.style.display = 'none';
        startSelect.disabled = false;
    }

    updatePreviews();
}

function populateEndTimes(slotItem) {
    const startSelect = slotItem.querySelector('.start-time-select');
    const endSelect = slotItem.querySelector('.end-time-select');
    const alertBox = slotItem.querySelector('.availability-alert');

    const unavailable = JSON.parse(slotItem.dataset.unavailable || '[]');
    const pending = JSON.parse(slotItem.dataset.pending || '[]');

    const startTime = startSelect.value;
    endSelect.innerHTML = '<option value="">-- Jam Selesai --</option>';

    if (!startTime) {
        endSelect.disabled = true;
        updatePreviews();
        return;
    }

    const startIndex = standardSlots.indexOf(startTime);
    let nextBlockedTime = '24:00';
    for (const item of unavailable) {
        if (item.start >= startTime && item.start < nextBlockedTime) {
            nextBlockedTime = item.start;
        }
    }

    for (let i = startIndex + 1; i < standardSlots.length; i++) {
        const slotTime = standardSlots[i];
        if (slotTime <= nextBlockedTime) {
            const opt = document.createElement('option');
            opt.value = slotTime;
            opt.textContent = slotTime;
            endSelect.appendChild(opt);
        } else {
            break;
        }
    }

    endSelect.disabled = false;

    const hasPending = pending.some(function (p) {
        return startTime < p.end && nextBlockedTime > p.start;
    });
    if (hasPending) {
        alertBox.className = 'alert alert-secondary p-2 small mt-2';
        alertBox.textContent = 'Jam yang Anda pilih bersinggungan dengan pengajuan berstatus pending. Pengajuan perubahan ini akan masuk ke antrian selanjutnya.';
        alertBox.style.display = 'block';
    } else {
        alertBox.style.display = 'none';
    }

    updatePreviews();
}

function updatePreviews() {
    const container = document.getElementById('previewTablesContainer');
    const items = document.querySelectorAll('.slot-item');
    let hasCompleteSlot = false;
    let tablesHtml = '';

    items.forEach(function (item) {
        const roomSelect = item.querySelector('.room-select');
        const dateInput = item.querySelector('.date-input');
        const startSelect = item.querySelector('.start-time-select');
        const endSelect = item.querySelector('.end-time-select');

        const selectedOpt = roomSelect.options[roomSelect.selectedIndex];
        let roomCode = '';
        if (selectedOpt) {
            roomCode = selectedOpt.dataset.code || selectedOpt.text || '';
        }
        const dateVal = dateInput.value;
        const startTime = startSelect.value;
        const endTime = endSelect.value;

        if (roomSelect.value && dateVal && startTime && endTime) {
            hasCompleteSlot = true;
            tablesHtml += `
                <div class="card mb-3 border">
                    <div class="card-header bg-warning text-dark py-2 fw-semibold">
                        Peminjaman ${roomCode} jam ${startTime}-${endTime}
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-bordered table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Laboratorium</th>
                                    <th>Tanggal</th>
                                    <th>Waktu Mulai</th>
                                    <th>Waktu Selesai</th>
                                    <th>Status Form</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="fw-bold">${roomCode}</td>
                                    <td>${dateVal}</td>
                                    <td>${startTime}</td>
                                    <td>${endTime}</td>
                                    <td><span class="badge text-bg-warning">Jadwal Pengganti</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            `;
        }
    });

    if (hasCompleteSlot) {
        container.innerHTML = tablesHtml;
    } else {
        container.innerHTML = '<div class="text-muted text-center py-3 preview-placeholder">Pilih ruangan, tanggal, dan jam pengganti di atas untuk menampilkan pratinjau.</div>';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('slotsContainer');
    const btnAdd = document.getElementById('btnAddSlot');

    btnAdd.addEventListener('click', function () {
        const firstSlot = container.querySelector('.slot-item');
        const clone = firstSlot.cloneNode(true);

        clone.querySelector('.room-select').value = '';
        clone.querySelector('.date-input').value = '';
        const startSelect = clone.querySelector('.start-time-select');
        const endSelect = clone.querySelector('.end-time-select');
        startSelect.innerHTML = '<option value="">Pilih Jam</option>';
        endSelect.innerHTML = '<option value="">Pilih Jam</option>';
        startSelect.disabled = true;
        endSelect.disabled = true;
        clone.querySelector('.availability-alert').style.display = 'none';
        delete clone.dataset.unavailable;
        delete clone.dataset.pending;

        container.appendChild(clone);
        updateSlotTitles();
    });

    window.bindBookingSlotRemoveHandler(container, 'Ruangan Pengganti #', updatePreviews);

    container.addEventListener('change', function (e) {
        const item = e.target.closest('.slot-item');
        if (e.target.classList.contains('room-select') || e.target.classList.contains('date-input')) {
            loadAvailability(item);
        } else if (e.target.classList.contains('start-time-select')) {
            populateEndTimes(item);
        } else if (e.target.classList.contains('end-time-select')) {
            updatePreviews();
        }
    });

    document.querySelectorAll('.slot-item').forEach(function (item) {
        if (item.querySelector('.room-select').value && item.querySelector('.date-input').value) {
            loadAvailability(item);
        }
    });
});
</script>
@endpush
@endsection
