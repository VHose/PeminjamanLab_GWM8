<script>
window.buildStandardLabSlots = function () {
    const list = [];
    for (let h = 7; h <= 21; h++) {
        let hPrefix = '';
        if (h < 10) {
            hPrefix = '0';
        }
        list.push(hPrefix + h + ':00');
        list.push(hPrefix + h + ':30');
    }
    list.push('22:00');
    return list;
};

window.syncBookingSlotRows = function (titlePrefix, onUpdateDone) {
    const items = document.querySelectorAll('.slot-item');
    items.forEach(function (item, index) {
        item.setAttribute('data-index', index);
        item.querySelector('.slot-title').textContent = titlePrefix + (index + 1);
        const removeBtn = item.querySelector('.btn-remove-slot');
        if (items.length > 1) {
            removeBtn.style.display = 'inline-block';
        } else {
            removeBtn.style.display = 'none';
        }

        item.querySelector('.room-select').name = 'slots[' + index + '][room_id]';
        item.querySelector('.date-input').name = 'slots[' + index + '][date]';
        item.querySelector('.start-time-select').name = 'slots[' + index + '][start]';
        item.querySelector('.end-time-select').name = 'slots[' + index + '][end]';
    });
    if (typeof window.syncIndonesianDateInputs === 'function') {
        window.syncIndonesianDateInputs(document);
    }
    if (typeof onUpdateDone === 'function') {
        onUpdateDone();
    }
};

window.validateBookingSlotDate = function (slotItem, dateVal, isInternalUser, minDateStr, minDateLabel, resetDropdownsOnError) {
    const alertBox = slotItem.querySelector('.availability-alert');
    const startSelect = slotItem.querySelector('.start-time-select');
    const endSelect = slotItem.querySelector('.end-time-select');

    if (!dateVal) {
        if (resetDropdownsOnError) {
            startSelect.disabled = true;
            endSelect.disabled = true;
            startSelect.innerHTML = '<option value="">Pilih Jam</option>';
            endSelect.innerHTML = '<option value="">Pilih Jam</option>';
        } else {
            startSelect.disabled = false;
            endSelect.disabled = false;
        }
        alertBox.style.display = 'none';
        return false;
    }

    const dateObj = new Date(dateVal + 'T00:00:00');
    if (dateObj.getDay() === 0) {
        alertBox.className = 'availability-alert alert alert-danger p-2 small mt-2';
        alertBox.textContent = 'Laboratorium tutup pada hari Minggu. Silakan pilih hari Senin - Sabtu.';
        alertBox.style.display = 'block';
        startSelect.disabled = true;
        endSelect.disabled = true;
        return false;
    }

    if (dateVal < minDateStr) {
        alertBox.className = 'availability-alert alert alert-danger p-2 small mt-2';
        if (isInternalUser) {
            alertBox.textContent = 'Tanggal peminjaman tidak boleh di masa lalu.';
        } else {
            alertBox.innerHTML = 'Waktu peminjaman minimal H-2. Paling cepat tanggal <strong>' + minDateLabel + '</strong>.';
        }
        alertBox.style.display = 'block';
        startSelect.disabled = true;
        endSelect.disabled = true;
        return false;
    }

    if (!resetDropdownsOnError) {
        startSelect.disabled = false;
        endSelect.disabled = false;
    }

    return true;
};

window.fetchBookingSlotAvailability = async function (availabilityBaseUrl, slotItem, roomId, dateVal, onLoaded, extraParams = {}) {
    const alertBox = slotItem.querySelector('.availability-alert');
    try {
        const params = new URLSearchParams({ room_id: roomId, date: dateVal });
        Object.keys(extraParams || {}).forEach(function (k) {
            if (extraParams[k] !== null && extraParams[k] !== undefined && extraParams[k] !== '') {
                params.set(k, String(extraParams[k]));
            }
        });
        const response = await fetch(`${availabilityBaseUrl}?${params.toString()}`);
        const data = await response.json();

        slotItem.dataset.unavailable = JSON.stringify(data.unavailable || []);
        slotItem.dataset.pending = JSON.stringify(data.pending || []);

        if (typeof onLoaded === 'function') {
            onLoaded(data);
        }
    } catch (err) {
        alertBox.className = 'availability-alert alert alert-danger p-2 small mt-2';
        alertBox.textContent = 'Gagal memeriksa ketersediaan ruangan.';
        alertBox.style.display = 'block';
    }
};

window.renderBookingPreviewCard = function (opts) {
    const borderClass = opts.borderClass || '';
    const headerClass = opts.headerClass || 'bg-primary text-white';
    const headerExtra = opts.headerExtra || '';
    const statusHeader = opts.statusHeader || 'Status Ketersediaan';
    const headerRowClass = headerExtra ? 'd-flex justify-content-between align-items-center' : '';
    const formattedDateVal = (typeof window.formatIndonesianDate === 'function' && opts.dateVal)
        ? (window.formatIndonesianDate(opts.dateVal, false) || opts.dateVal)
        : opts.dateVal;

    return `
        <div class="card mb-3 border ${borderClass}">
            <div class="card-header ${headerClass} py-2 fw-semibold ${headerRowClass}">
                <span>${opts.titleHtml}</span>
                ${headerExtra}
            </div>
            <div class="card-body p-0">
                <table class="table table-bordered table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Laboratorium</th>
                            <th>Tanggal</th>
                            <th>Waktu Mulai</th>
                            <th>Waktu Selesai</th>
                            <th>${statusHeader}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="fw-bold">${opts.roomCode}</td>
                            <td>${formattedDateVal}</td>
                            <td>${opts.startTime}</td>
                            <td>${opts.endTime}</td>
                            <td>${opts.statusHtml}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    `;
};

window.bindBookingSlotRemoveHandler = function (container, titlePrefix, onUpdateDone) {
    container.addEventListener('click', function (e) {
        if (e.target.classList.contains('btn-remove-slot')) {
            const item = e.target.closest('.slot-item');
            if (document.querySelectorAll('.slot-item').length > 1) {
                item.remove();
                window.syncBookingSlotRows(titlePrefix, onUpdateDone);
            }
        }
    });
};
</script>
