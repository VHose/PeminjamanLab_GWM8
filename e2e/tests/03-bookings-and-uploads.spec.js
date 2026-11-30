const { test, expect } = require('./screenshot-test');
const {
  fixturePath,
  loginAs,
  logout,
  confirmAppDialog,
  bypassHtml5Validation,
  futureNonSundayDate,
  futureSundayDate,
  expectValidationRejected,
} = require('./helpers');

test.describe('3. Peminjaman Ruangan, Lampiran Upload, Persetujuan, Reschedule, & Filter', () => {
  test('3A-1. Form Pengajuan Peminjaman (/bookings/create) — Matriks Kombinasi Input Negatif (Kosong, Jam Terbalik, Bentrok Internal, Minggu/H+2 Server, & Batas Panjang)', async ({ page }) => {
    await loginAs(page, 'visitor');
    const offsetDays = 180 + ((Math.floor(Date.now() / 1000) % 35) * 7);
    const validSat = futureNonSundayDate(offsetDays, 6);

    // Ambil tanggal tepat 1 hari sebelum batas min H+2 milik server agar konsisten di semua zona waktu (UTC / WIB)
    const getOneDayBeforeServerMin = async () => {
      const minAttr = await page.locator('input[name="slots[0][date]"]').getAttribute('min');
      const d = new Date(`${minAttr}T12:00:00Z`);
      d.setUTCDate(d.getUTCDate() - 1);
      // Pastikan bukan hari Minggu agar benar-benar menguji cabang validasi < H+2 (bukan cabang Minggu)
      if (d.getUTCDay() === 0) {
        d.setUTCDate(d.getUTCDate() - 1);
      }
      return d.toISOString().slice(0, 10);
    };

    // 1. Semua field wajib dikosongkan (bypass HTML5 untuk menguji server-side validation)
    await page.goto('/bookings/create');
    const lessThanH2Str = await getOneDayBeforeServerMin();
    await bypassHtml5Validation(page, '#bookingForm');
    await page.locator('input[name="pic_name"]').fill('');
    await page.locator('input[name="pic_phone"]').fill('');
    await page.locator('textarea[name="purpose"]').fill('');
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /wajib diisi|Pilih Ruangan|pilih 1 ruangan/i);

    // 2. Sebagian kosong: pic_name & pic_phone valid, purpose kosong
    await page.goto('/bookings/create');
    await bypassHtml5Validation(page, '#bookingForm');
    await page.locator('input[name="pic_name"]').fill('Valentino Hose');
    await page.locator('input[name="pic_phone"]').fill('081234567890');
    await page.locator('textarea[name="purpose"]').fill('');
    await page.locator('select[name="slots[0][room_id]"]').selectOption('PROG2');
    await page.locator('input[name="slots[0][date]"]').fill(validSat);
    await page.waitForTimeout(300);
    await page.locator('select[name="slots[0][start]"]').selectOption('19:00');
    await page.locator('select[name="slots[0][end]"]').selectOption('20:00');
    await expect(page.locator('#btnSubmit')).toBeEnabled();
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /Tujuan kegiatan wajib diisi/i);

    // 3. Tanggal kurang dari H+2 -> UI menampilkan alert H+2 & menonaktifkan tombol submit
    await page.goto('/bookings/create');
    await page.locator('select[name="slots[0][room_id]"]').selectOption('PROG2');
    await page.locator('input[name="slots[0][date]"]').fill(lessThanH2Str);
    await page.locator('input[name="slots[0][date]"]').dispatchEvent('change');
    await expect(page.locator('.slot-item .alert-danger').first()).toContainText(/minimal 2 hari/i);
    await expect(page.locator('#btnSubmit')).toBeDisabled();
    await page.captureStep('peringatan-tanggal-kurang-h2');

    // 4. Tanggal jatuh pada Hari Minggu (fresh page load) -> UI menampilkan alert tutup hari Minggu & disable submit
    const sundayStr = futureSundayDate(6);
    await page.goto('/bookings/create');
    await page.locator('select[name="slots[0][room_id]"]').selectOption('PROG2');
    await page.locator('input[name="slots[0][date]"]').fill(sundayStr);
    await page.locator('input[name="slots[0][date]"]').dispatchEvent('change');
    await expect(page.locator('.slot-item .alert-danger').first()).toContainText(/Minggu/i);
    await expect(page.locator('#btnSubmit')).toBeDisabled();
    await page.captureStep('peringatan-tutup-hari-minggu');

    // 5. Jam selesai <= Jam mulai -> terdeteksi Jadwal Bentrok & tombol submit disabled
    await page.goto('/bookings/create');
    await page.locator('select[name="slots[0][room_id]"]').selectOption('PROG2');
    await page.locator('input[name="slots[0][date]"]').fill(validSat);
    await page.waitForTimeout(300);
    await expect(page.locator('select[name="slots[0][start]"]')).toBeEnabled();
    await page.locator('select[name="slots[0][start]"]').selectOption('15:00');
    await page.locator('select[name="slots[0][end]"]').selectOption('14:00');
    await expect(page.locator('#previewTablesContainer')).toContainText(/Jam Selesai harus lebih besar dari Jam Mulai/i);
    await expect(page.locator('#btnSubmit')).toBeDisabled();

    // 6. Bentrok internal antar 2 slot ruangan yang sama dalam 1 form + uji tombol Hapus slot
    await page.locator('select[name="slots[0][start]"]').selectOption('13:00');
    await page.locator('select[name="slots[0][end]"]').selectOption('15:00');
    await page.locator('#btnAddSlot').click();
    const secondSlot = page.locator('.slot-item').nth(1);
    await secondSlot.locator('.room-select').selectOption('PROG2');
    await secondSlot.locator('.date-input').fill(validSat);
    await page.waitForTimeout(300);
    await secondSlot.locator('.start-time-select').selectOption('14:00');
    await secondSlot.locator('.end-time-select').selectOption('16:00');
    await expect(page.locator('#previewTablesContainer')).toContainText(/Bentrok dengan pilihan Ruangan #1/i);
    await expect(page.locator('#btnSubmit')).toBeDisabled();

    await secondSlot.locator('.btn-remove-slot').click();
    await expect(page.locator('.slot-item')).toHaveCount(1);
    await expect(page.locator('#btnSubmit')).toBeEnabled();

    // 7. Batas panjang karakter berlebih (pic_name > 70, pic_phone > 15, purpose > 255)
    await bypassHtml5Validation(page, '#bookingForm');
    await page.locator('input[name="pic_name"]').fill('P'.repeat(75));
    await page.locator('input[name="pic_phone"]').fill('0812345678901234567');
    await page.locator('textarea[name="purpose"]').fill('T'.repeat(265));
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /tidak boleh lebih dari|Informasi terlalu panjang/i);
  });

  test('3A-2. Pemulihan Form Setelah User Salah Pilih Tanggal (< H+2 lalu Diganti ke Tanggal Valid >= H+2)', async ({ page }) => {
    await loginAs(page, 'visitor');
    const offsetDays = 220 + ((Math.floor(Date.now() / 1000) % 35) * 7);
    const validSat = futureNonSundayDate(offsetDays, 6);

    await page.goto('/bookings/create');
    const minAttr = await page.locator('input[name="slots[0][date]"]').getAttribute('min');
    const d = new Date(`${minAttr}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() - 1);
    if (d.getUTCDay() === 0) d.setUTCDate(d.getUTCDate() - 1);
    const lessThanH2Str = d.toISOString().slice(0, 10);

    await page.locator('select[name="slots[0][room_id]"]').selectOption('PROG2');

    // User awalnya salah memilih tanggal < H+2
    await page.locator('input[name="slots[0][date]"]').fill(lessThanH2Str);
    await page.locator('input[name="slots[0][date]"]').dispatchEvent('change');
    await expect(page.locator('#btnSubmit')).toBeDisabled();

    // User kemudian memperbaiki tanggal ke hari Sabtu yang valid (>= H+2) tanpa reload halaman
    await page.locator('input[name="slots[0][date]"]').fill(validSat);
    await page.waitForTimeout(350);
    await page.locator('select[name="slots[0][start]"]').selectOption('18:00');
    await page.locator('select[name="slots[0][end]"]').selectOption('19:30');

    await expect(
      page.locator('#btnSubmit'),
      'Tombol Kirim Pengajuan seharusnya kembali aktif setelah tanggal diperbaiki ke >= H+2'
    ).toBeEnabled();
  });

  test('3B. Matriks File Upload Lampiran Kegiatan (Negatif: .exe, .txt, >5MB, >5 berkas; Positif: PDF, PNG+JPG+DOCX)', async ({ page }) => {
    await loginAs(page, 'visitor');
    const validSat = futureNonSundayDate(12, 6);

    async function fillBaseBookingForm() {
      await page.goto('/bookings/create');
      await page.locator('input[name="pic_name"]').fill('Panitia Seminar E2E');
      await page.locator('input[name="pic_phone"]').fill('08123456789');
      await page.locator('textarea[name="purpose"]').fill('Pengujian Upload Berkas Pendukung Kegiatan');
      await page.locator('select[name="slots[0][room_id]"]').selectOption('ENT2');
      await page.locator('input[name="slots[0][date]"]').fill(validSat);
      await page.locator('input[name="slots[0][date]"]').dispatchEvent('change');
      await page.locator('select[name="slots[0][start]"]').selectOption('18:00');
      await page.locator('select[name="slots[0][end]"]').selectOption('19:00');
      await expect(page.locator('#btnSubmit')).toBeEnabled();
    }

    // 1. Negatif: Ekstensi berbahaya (.exe)
    await fillBaseBookingForm();
    await page.locator('#attachments').setInputFiles(fixturePath('invalid-script.exe'));
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /pdf|jpg|png|mimes|type/i);

    // 2. Negatif: Ekstensi teks (.txt tidak diizinkan untuk lampiran peminjaman)
    await fillBaseBookingForm();
    await page.locator('#attachments').setInputFiles(fixturePath('invalid-notes.txt'));
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /pdf|jpg|png|mimes|type/i);

    // 3. Negatif: Ukuran berkas melebihi 5 MB (oversized-6mb.pdf)
    await fillBaseBookingForm();
    await page.locator('#attachments').setInputFiles(fixturePath('oversized-6mb.pdf'));
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /5120|kilobytes|5 MB|ukurannya|failed/i);

    // 4. Negatif: Lebih dari 5 berkas sekaligus (6 berkas PDF)
    await fillBaseBookingForm();
    await page.locator('#attachments').setInputFiles([
      fixturePath('valid-extra-1.pdf'),
      fixturePath('valid-extra-2.pdf'),
      fixturePath('valid-extra-3.pdf'),
      fixturePath('valid-extra-4.pdf'),
      fixturePath('valid-extra-5.pdf'),
      fixturePath('valid-extra-6.pdf'),
    ]);
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /5|attachments/i);

    // 5. Positif: Multi-berkas valid (PDF + PNG + JPG + DOCX) sekaligus + karakter khusus aman
    const fs = require('fs');
    const uniqueDocName = `surat-izin-${Date.now()}.pdf`;
    await fillBaseBookingForm();
    await page.locator('textarea[name="purpose"]').fill("Workshop AI & Cloud '26 (Sesi Khusus) #E2EUpload");
    await page.locator('#attachments').setInputFiles([
      {
        name: uniqueDocName,
        mimeType: 'application/pdf',
        buffer: fs.readFileSync(fixturePath('valid-document.pdf')),
      },
      {
        name: `poster-${Date.now()}.png`,
        mimeType: 'image/png',
        buffer: fs.readFileSync(fixturePath('valid-image.png')),
      },
      {
        name: `foto-${Date.now()}.jpg`,
        mimeType: 'image/jpeg',
        buffer: fs.readFileSync(fixturePath('valid-photo.jpg')),
      },
      {
        name: `proposal-${Date.now()}.docx`,
        mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        buffer: fs.readFileSync(fixturePath('valid-proposal.docx')),
      },
    ]);
    await expect(page.locator('#fileListPreview')).toContainText('Berkas yang dipilih (4)');
    await page.locator('#btnSubmit').click();

    await expect(page).toHaveURL(/\/bookings\/\d+$/);
    await expect(page.locator('body')).toContainText('4 Berkas');
    await expect(page.locator('body')).toContainText(uniqueDocName);

    // Unduh berkas dengan nama unik berhasil 200 OK
    const uniqueDownloadHref = await page
      .locator('.list-group-item', { hasText: uniqueDocName })
      .locator('a', { hasText: 'Unduh' })
      .getAttribute('href');
    const dlResp = await page.request.get(uniqueDownloadHref);
    expect(dlResp.status()).toBe(200);

    await page.locator('form[action$="/cancel"] button[type="submit"]').click();
    await confirmAppDialog(page);
    await expect(page.locator('body')).toContainText('Dibatalkan');
  });

  test('3B-2. Unduh Lampiran Ketika Dua Peminjaman Berbeda Mengunggah Nama Berkas yang Sama (valid-document.pdf)', async ({ page }) => {
    await loginAs(page, 'visitor');
    const validSat = futureNonSundayDate(19, 6);

    await page.goto('/bookings/create');
    await page.locator('input[name="pic_name"]').fill('Uji Nama Berkas Kembar');
    await page.locator('input[name="pic_phone"]').fill('08123456780');
    await page.locator('textarea[name="purpose"]').fill('Uji Unduh Lampiran Nama Sama Antar Booking');
    await page.locator('select[name="slots[0][room_id]"]').selectOption('ENT2');
    await page.locator('input[name="slots[0][date]"]').fill(validSat);
    await page.locator('input[name="slots[0][date]"]').dispatchEvent('change');
    await page.locator('select[name="slots[0][start]"]').selectOption('20:00');
    await page.locator('select[name="slots[0][end]"]').selectOption('21:00');
    await page.locator('#attachments').setInputFiles(fixturePath('valid-document.pdf'));
    await page.locator('#btnSubmit').click();
    await expect(page).toHaveURL(/\/bookings\/\d+$/);

    const downloadHref = await page.locator('a', { hasText: 'Unduh' }).first().getAttribute('href');

    // Batalkan dulu agar slot jadwal kembali bersih, lalu buka link lampiran di halaman agar tampilan 404 terekam di screenshot
    await page.locator('form[action$="/cancel"] button[type="submit"]').click();
    await confirmAppDialog(page);

    const dlResp = await page.goto(downloadHref);

    expect(
      dlResp.status(),
      'Mengunduh lampiran valid-document.pdf pada booking baru seharusnya HTTP 200 meskipun booking sebelumnya pernah mengunggah nama file yang sama'
    ).toBe(200);
  });

  test('3C. Alur Lengkap Approval Kaprodi & Kalab (Partial Approval, Tolak Tanpa Alasan, Reschedule, & Search/Filter)', async ({ page }) => {
    test.setTimeout(180000);
    const randomWeeksAhead = 8 + (Math.floor(Date.now() / 1000) % 25);
    const targetSat = futureNonSundayDate(randomWeeksAhead * 7, 6);
    const rescheduleSat = futureNonSundayDate((randomWeeksAhead + 1) * 7, 6);
    const uniqueTag = `E2EFlow-${Date.now().toString().slice(-5)}`;

    await loginAs(page, 'visitor');

    // Buat Booking A (untuk ditolak Kaprodi)
    await page.goto('/bookings/create');
    await page.locator('input[name="pic_name"]').fill(`Pemohon Tolak ${uniqueTag}`);
    await page.locator('input[name="pic_phone"]').fill('08111222333');
    await page.locator('textarea[name="purpose"]').fill(`Uji Penolakan Kaprodi ${uniqueTag}`);
    await page.locator('select[name="slots[0][room_id]"]').selectOption('ADV4');
    await page.locator('input[name="slots[0][date]"]').fill(targetSat);
    await page.locator('input[name="slots[0][date]"]').dispatchEvent('change');
    await page.locator('select[name="slots[0][start]"]').selectOption('18:00');
    await page.locator('select[name="slots[0][end]"]').selectOption('19:30');
    await page.locator('#btnSubmit').click();
    await expect(page).toHaveURL(/\/bookings\/(\d+)$/);
    const bookingRejectId = page.url().match(/\/bookings\/(\d+)$/)[1];

    // Buat Booking B (2 Ruangan jam berurutan agar lolos PK komposit saat ini: ENT1 18:00-19:30 & ENT2 19:30-21:00)
    await page.goto('/bookings/create');
    await page.locator('input[name="pic_name"]').fill(`Pemohon Partial ${uniqueTag}`);
    await page.locator('input[name="pic_phone"]').fill('08111222444');
    await page.locator('textarea[name="purpose"]').fill(`Uji Partial & Reschedule ${uniqueTag}`);
    await page.locator('select[name="slots[0][room_id]"]').selectOption('ENT1');
    await page.locator('input[name="slots[0][date]"]').fill(targetSat);
    await page.locator('input[name="slots[0][date]"]').dispatchEvent('change');
    await page.locator('select[name="slots[0][start]"]').selectOption('18:00');
    await page.locator('select[name="slots[0][end]"]').selectOption('19:30');

    await page.locator('#btnAddSlot').click();
    const slot2 = page.locator('.slot-item').nth(1);
    await slot2.locator('.room-select').selectOption('ENT2');
    await slot2.locator('.date-input').fill(targetSat);
    await slot2.locator('.date-input').dispatchEvent('change');
    await slot2.locator('.start-time-select').selectOption('19:30');
    await slot2.locator('.end-time-select').selectOption('21:00');
    await page.locator('#btnSubmit').click();
    await expect(page).toHaveURL(/\/bookings\/(\d+)$/);
    const bookingMainId = page.url().match(/\/bookings\/(\d+)$/)[1];

    await logout(page);

    // 2. Login sebagai Kaprodi -> uji Filter, Search, Tolak Tanpa Alasan, Tolak >150 char, Tolak Valid, & Setujui
    await loginAs(page, 'kaprodi');
    await page.goto('/approvals');

    // Uji apakah DataTables & Filter di /approvals bekerja (catatan: jika DataTables gagal init karena targets:[2,4,5,6], search box tidak ter-render)
    const approvalSearch = page.locator('#pendingBookingsTable_filter input[type="search"]');
    if ((await approvalSearch.count()) > 0) {
      await page.locator('#approvalRoomFilter').selectOption('ENT1');
      await page.locator('#approvalStatusFilter').selectOption('0');
      await expect(page.locator('#btnResetApprovalFilter')).toBeVisible();
      await expect(page.locator('#pendingBookingsTable tbody')).not.toContainText(`#${bookingRejectId}`);
      await page.locator('#btnResetApprovalFilter').click();

      await approvalSearch.fill('XYZ_TIDAK_COCOK_999');
      await expect(page.locator('#pendingBookingsTable tbody')).toContainText(/Tidak ada pengajuan yang cocok/i);
      await approvalSearch.fill(uniqueTag);
      await expect(page.locator('#pendingBookingsTable tbody')).toContainText(`#${bookingRejectId}`);
      await approvalSearch.fill('');
    }

    // Kaprodi menolak Booking A tanpa alasan -> ditolak server
    const rowReject = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${bookingRejectId}` });
    await rowReject.locator('button', { hasText: 'Tolak Pengajuan' }).click();
    await bypassHtml5Validation(page, `#rejectKaprodi-${bookingRejectId} form`);
    await rowReject.locator(`#rejectKaprodi-${bookingRejectId} button[type="submit"]`).click();
    await expectValidationRejected(page, /notes|wajib/i);

    // Kaprodi menolak Booking A dengan alasan > 150 karakter -> ditolak max:150
    const rowRejectRetry = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${bookingRejectId}` });
    await rowRejectRetry.locator('button', { hasText: 'Tolak Pengajuan' }).click();
    await rowRejectRetry.locator(`#rejectKaprodi-${bookingRejectId} textarea[name="notes"]`).fill('R'.repeat(160));
    await rowRejectRetry.locator(`#rejectKaprodi-${bookingRejectId} button[type="submit"]`).click();
    await expectValidationRejected(page, /150|notes/i);

    // Kaprodi menolak Booking A dengan alasan valid
    const rowRejectValid = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${bookingRejectId}` });
    await rowRejectValid.locator('button', { hasText: 'Tolak Pengajuan' }).click();
    await rowRejectValid.locator(`#rejectKaprodi-${bookingRejectId} textarea[name="notes"]`).fill('Bentrok kegiatan akreditasi prodi.');
    await rowRejectValid.locator(`#rejectKaprodi-${bookingRejectId} button[type="submit"]`).click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Keputusan Kaprodi berhasil disimpan/i);

    // Kaprodi menyetujui Booking B -> diteruskan ke Kalab
    const rowMain = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${bookingMainId}` });
    await rowMain.locator('button', { hasText: 'Setujui (Lanjut ke Kalab)' }).click();
    await confirmAppDialog(page);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Keputusan Kaprodi berhasil disimpan/i);

    await logout(page);

    // 3. Login sebagai Kepala Lab -> Partial Approval (Setujui ENT1, Tolak ENT2)
    await loginAs(page, 'kalab');
    await page.goto('/approvals');
    const kalabRow = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${bookingMainId}` });
    await expect(kalabRow).toBeVisible();

    await kalabRow.locator('button', { hasText: 'Setujui' }).first().click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Keputusan untuk ruangan berhasil disimpan/i);

    // Tolak ruangan kedua tanpa alasan dulu (negatif) lalu dengan alasan valid
    const kalabRowAfter = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${bookingMainId}` });
    await kalabRowAfter.locator('button', { hasText: 'Tolak...' }).first().click();
    await bypassHtml5Validation(page, 'main form');
    await kalabRowAfter.locator('button', { hasText: 'Kirim Tolak' }).first().click();
    await expectValidationRejected(page, /notes|wajib/i);

    const kalabRowFinal = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${bookingMainId}` });
    await kalabRowFinal.locator('button', { hasText: 'Tolak...' }).first().click();
    await kalabRowFinal.locator('textarea[name="notes"]').first().fill('Unit PC ENT2 sedang maintenance.');
    await kalabRowFinal.locator('button', { hasText: 'Kirim Tolak' }).first().click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Keputusan untuk ruangan berhasil disimpan/i);

    await logout(page);

    // 4. Login kembali sebagai Visitor -> Uji Search & Kombinasi Filter di /bookings + Ajukan Reschedule
    await loginAs(page, 'visitor');
    await page.goto('/bookings');

    const searchInput = page.locator('#bookingsTable_filter input[type="search"]');
    await searchInput.fill('TIDAK_MUNGKIN_ADA_9999');
    await expect(page.locator('#bookingsTable tbody')).toContainText(/Tidak ada data yang cocok/i);

    await searchInput.fill(uniqueTag.slice(-4));
    await expect(page.locator('#bookingsTable tbody')).toContainText(`#${bookingMainId}`);
    await searchInput.fill('');

    // Kombinasi Filter: Ruangan ENT1 + Status Disetujui (2)
    await page.locator('#bookingRoomFilter').selectOption('ENT1');
    await page.locator('#bookingStatusFilter').selectOption('2');
    await expect(page.locator('#btnResetBookingFilter')).toBeVisible();
    await expect(page.locator('#bookingsTable tbody')).toContainText(`#${bookingMainId}`);
    await expect(page.locator('#bookingsTable tbody')).not.toContainText(`#${bookingRejectId}`);

    await page.locator('#btnResetBookingFilter').click();
    await expect(page.locator('#btnResetBookingFilter')).toBeHidden();
    await expect(page.locator('#bookingsTable tbody')).toContainText(`#${bookingRejectId}`);

    // Reschedule Booking B
    await page.goto(`/bookings/${bookingMainId}/change`);
    await expect(page.locator('h1')).toContainText('Pengajuan Perubahan Jadwal');

    await bypassHtml5Validation(page, '#changeForm');
    await page.locator('textarea[name="notes"]').fill('');
    await page.locator('#changeForm button[type="submit"]').click();
    await expectValidationRejected(page, /Alasan mengubah jadwal|Minimal pilih 1 ruangan/i);

    await page.goto(`/bookings/${bookingMainId}/change`);
    await page.locator('textarea[name="notes"]').fill('Pembicara tamu meminta pemindahan ke minggu depan.');
    await page.locator('select[name="slots[0][room_id]"]').selectOption('ENT1');
    await page.locator('input[name="slots[0][date]"]').fill(rescheduleSat);
    await expect(page.locator('select[name="slots[0][start]"]')).toBeEnabled();
    await expect(page.locator('select[name="slots[0][start]"] option[value="18:00"]')).toBeAttached();
    await page.locator('select[name="slots[0][start]"]').selectOption('18:00');
    await expect(page.locator('select[name="slots[0][end]"]')).toBeEnabled();
    await page.locator('select[name="slots[0][end]"]').selectOption('19:30');
    await page.locator('#changeForm button[type="submit"]').click();

    await expect(page).toHaveURL(/\/bookings\/(\d+)$/);
    const rescheduleBookingId = page.url().match(/\/bookings\/(\d+)$/)[1];
    await expect(page.locator('body')).toContainText('Menunggu Kalab');

    await logout(page);

    // 5. Kalab menyetujui Reschedule -> Booking lama otomatis Dibatalkan
    await loginAs(page, 'kalab');
    await page.goto('/approvals');
    const reschedRow = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${rescheduleBookingId}` });
    await reschedRow.locator('button', { hasText: 'Setujui' }).first().click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil disimpan/i);

    await page.goto(`/bookings/${bookingMainId}`);
    await expect(page.locator('body')).toContainText('Dibatalkan');

    // Bersihkan booking reschedule
    await logout(page);
    await loginAs(page, 'visitor');
    await page.goto(`/bookings/${rescheduleBookingId}`);
    await page.locator('form[action$="/cancel"] button[type="submit"]').click();
    await confirmAppDialog(page);
    await expect(page.locator('body')).toContainText('Dibatalkan');
  });

  test('3D. Pengajuan Multi-Ruangan Berbeda pada Tanggal & Jam Mulai yang Sama (ENT1 & ENT2 pukul 19:30-21:00) & Filter DataTables di /approvals', async ({ page }) => {
    const sameSat = futureNonSundayDate(47, 6);
    await loginAs(page, 'visitor');

    await page.goto('/bookings/create');
    await page.locator('input[name="pic_name"]').fill('Panitia Lomba Serentak');
    await page.locator('input[name="pic_phone"]').fill('081299988877');
    await page.locator('textarea[name="purpose"]').fill('Uji Lomba Serentak 2 Ruangan Jam Sama');
    await page.locator('select[name="slots[0][room_id]"]').selectOption('ENT1');
    await page.locator('input[name="slots[0][date]"]').fill(sameSat);
    await page.locator('input[name="slots[0][date]"]').dispatchEvent('change');
    await page.locator('select[name="slots[0][start]"]').selectOption('19:30');
    await page.locator('select[name="slots[0][end]"]').selectOption('21:00');

    await page.locator('#btnAddSlot').click();
    const slot2 = page.locator('.slot-item').nth(1);
    await slot2.locator('.room-select').selectOption('ENT2');
    await slot2.locator('.date-input').fill(sameSat);
    await slot2.locator('.date-input').dispatchEvent('change');
    await slot2.locator('.start-time-select').selectOption('19:30');
    await slot2.locator('.end-time-select').selectOption('21:00');

    await page.locator('#btnSubmit').click();
    await expect(
      page,
      'Peminjaman 2 ruangan berbeda (ENT1 & ENT2) pada tanggal dan jam mulai yang sama seharusnya berhasil tanpa HTTP 500 Duplicate Primary Key'
    ).toHaveURL(/\/bookings\/\d+$/);
  });

  test('3E. Inisialisasi Pencarian & Kombinasi Filter DataTables pada Halaman Persetujuan (/approvals)', async ({ page }) => {
    await loginAs(page, 'kaprodi');
    await page.goto('/approvals');
    await expect(
      page.locator('#pendingBookingsTable_filter input[type="search"]'),
      'Tabel #pendingBookingsTable pada /approvals seharusnya berhasil menginisialisasi kotak pencarian DataTables'
    ).toBeVisible();
  });
});
