const fs = require('fs');
const { test, expect } = require('../fixtures/role-fixtures');
const {
  fixturePath,
  bypassHtml5Validation,
  futureNonSundayDate,
  futureSundayDate,
  expectValidationRejected,
} = require('./helpers');
const {
  fillSlotItem,
  submitBookingViaForm,
  openApprovalDetailByText,
  decideApprovalChecklist,
  rescheduleBookingViaForm,
  cancelBookingById,
} = require('../fixtures/booking-helpers');

test.describe('3. Peminjaman Ruangan, Lampiran Upload, Persetujuan, Reschedule, & Filter', () => {
  test('3A-1. Form Pengajuan Peminjaman (/bookings/create) — Matriks Kombinasi Input Negatif (Kosong, Jam Terbalik, Bentrok Internal, Minggu/H+2 Server, & Batas Panjang)', async ({
    visitorPage: page,
  }) => {
    const offsetDays = 180 + ((Math.floor(Date.now() / 1000) % 25) * 7);
    const validSat = futureNonSundayDate(offsetDays, 6);

    const getOneDayBeforeServerMin = async () => {
      const minAttr = await page.locator('input[name="slots[0][date]"]').getAttribute('min');
      const d = new Date(`${minAttr}T12:00:00Z`);
      d.setUTCDate(d.getUTCDate() - 1);
      if (d.getUTCDay() === 0) {
        d.setUTCDate(d.getUTCDate() - 1);
      }
      return d.toISOString().slice(0, 10);
    };

    // 1. Semua field wajib dikosongkan (bypass HTML5 untuk menguji validasi backend)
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
    await fillSlotItem(page, page.locator('.slot-item').first(), {
      roomId: 'PROG2',
      date: validSat,
      start: '19:00',
      end: '20:00',
    });
    await expect(page.locator('#btnSubmit')).toBeEnabled();
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /Tujuan kegiatan wajib diisi/i);

    // 3. Tanggal kurang dari H+2 -> UI menampilkan alert H+2 & menonaktifkan tombol submit
    await page.goto('/bookings/create');
    await page.locator('select[name="slots[0][room_id]"]').selectOption('PROG2');
    await page.locator('input[name="slots[0][date]"]').fill(lessThanH2Str);
    await expect(page.locator('.slot-item .alert-danger').first()).toContainText(/minimal H-2|minimal 2 hari/i);
    await expect(page.locator('#btnSubmit')).toBeDisabled();

    // 4. Tanggal jatuh pada Hari Minggu -> UI menampilkan alert tutup hari Minggu & disable submit
    const sundayStr = futureSundayDate(6);
    await page.goto('/bookings/create');
    await page.locator('select[name="slots[0][room_id]"]').selectOption('PROG2');
    await page.locator('input[name="slots[0][date]"]').fill(sundayStr);
    await expect(page.locator('.slot-item .alert-danger').first()).toContainText(/Minggu/i);
    await expect(page.locator('#btnSubmit')).toBeDisabled();

    // 5. Jam selesai <= Jam mulai -> terdeteksi Jadwal Bentrok & tombol submit disabled
    await page.goto('/bookings/create');
    await fillSlotItem(page, page.locator('.slot-item').first(), {
      roomId: 'PROG2',
      date: validSat,
      start: '15:00',
      end: '14:00',
    });
    await expect(page.locator('#previewTablesContainer')).toContainText(/Jam Selesai harus lebih besar dari Jam Mulai/i);
    await expect(page.locator('#btnSubmit')).toBeDisabled();

    // 6. Bentrok internal antar 2 slot ruangan yang sama dalam 1 form + uji tombol Hapus slot
    await page.locator('select[name="slots[0][start]"]').selectOption('13:00');
    await page.locator('select[name="slots[0][end]"]').selectOption('15:00');
    await page.locator('#btnAddSlot').click();
    const secondSlot = page.locator('.slot-item').nth(1);
    await fillSlotItem(page, secondSlot, {
      roomId: 'PROG2',
      date: validSat,
      start: '14:00',
      end: '16:00',
    });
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

  test('3A-2. Pemulihan Form Setelah User Salah Pilih Tanggal (< H+2 lalu Diganti ke Tanggal Valid >= H+2)', async ({
    visitorPage: page,
  }) => {
    const offsetDays = 210 + ((Math.floor(Date.now() / 1000) % 25) * 7);
    const validSat = futureNonSundayDate(offsetDays, 6);

    await page.goto('/bookings/create');
    const minAttr = await page.locator('input[name="slots[0][date]"]').getAttribute('min');
    const d = new Date(`${minAttr}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() - 1);
    if (d.getUTCDay() === 0) d.setUTCDate(d.getUTCDate() - 1);
    const lessThanH2Str = d.toISOString().slice(0, 10);

    await page.locator('select[name="slots[0][room_id]"]').selectOption('PROG2');
    await page.locator('input[name="slots[0][date]"]').fill(lessThanH2Str);
    await expect(page.locator('#btnSubmit')).toBeDisabled();

    // Perbaiki ke tanggal valid (>= H+2) sambil menunggu response /availability
    await Promise.all([
      page.waitForResponse((resp) => resp.url().includes('/availability') && resp.status() === 200),
      page.locator('input[name="slots[0][date]"]').fill(validSat),
    ]);
    await page.locator('select[name="slots[0][start]"]').selectOption('18:00');
    await page.locator('select[name="slots[0][end]"]').selectOption('19:30');

    await expect(
      page.locator('#btnSubmit'),
      'Tombol Kirim Pengajuan seharusnya kembali aktif setelah tanggal diperbaiki ke >= H+2'
    ).toBeEnabled();
  });

  test('3B. Matriks File Upload Lampiran Kegiatan (Negatif: .exe, .txt, >2MB; Positif: 1 Berkas PDF Valid & Unduh)', async ({
    visitorPage: page,
  }) => {
    const validSat = futureNonSundayDate(25, 6);

    async function fillBaseBookingForm() {
      await page.goto('/bookings/create');
      await page.locator('input[name="pic_name"]').fill('Panitia Seminar E2E');
      await page.locator('input[name="pic_phone"]').fill('08123456789');
      await page.locator('textarea[name="purpose"]').fill('Pengujian Upload Berkas Pendukung Kegiatan');
      await fillSlotItem(page, page.locator('.slot-item').first(), {
        roomId: 'ENT2',
        date: validSat,
        start: '18:00',
        end: '19:00',
      });
      await expect(page.locator('#btnSubmit')).toBeEnabled();
    }

    // 1. Negatif: Ekstensi berbahaya (.exe)
    await fillBaseBookingForm();
    await page.locator('#attachments').setInputFiles(fixturePath('invalid-script.exe'));
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /pdf|jpg|png|mimes|type/i);

    // 2. Negatif: Ekstensi teks (.txt tidak diizinkan)
    await fillBaseBookingForm();
    await page.locator('#attachments').setInputFiles(fixturePath('invalid-notes.txt'));
    await page.locator('#btnSubmit').click();
    await expectValidationRejected(page, /pdf|jpg|png|mimes|type/i);

    // 3. Negatif: Ukuran berkas melebihi 2 MB (oversized-6mb.pdf) -> ditolak langsung di UI preview
    await fillBaseBookingForm();
    await page.locator('#attachments').setInputFiles(fixturePath('oversized-6mb.pdf'));
    await expect(page.locator('#fileListPreview .alert-danger')).toContainText(/melebihi batas maksimal 2 MB/i);

    // 4. Positif: 1 berkas PDF valid + karakter khusus aman
    const uniqueDocName = `surat-izin-${Date.now()}.pdf`;
    await fillBaseBookingForm();
    await page.locator('textarea[name="purpose"]').fill("Workshop AI & Cloud '26 (Sesi Khusus) #E2EUpload");
    await page.locator('#attachments').setInputFiles({
      name: uniqueDocName,
      mimeType: 'application/pdf',
      buffer: fs.readFileSync(fixturePath('valid-document.pdf')),
    });
    await expect(page.locator('#fileListPreview')).toContainText(uniqueDocName);
    await page.locator('#btnSubmit').click();

    await expect(page).toHaveURL(/\/bookings\/(\d+)$/);
    const bookingId = page.url().match(/\/bookings\/(\d+)$/)[1];
    await expect(page.locator('body')).toContainText('1 Berkas');
    await expect(page.locator('body')).toContainText(uniqueDocName);

    const uniqueDownloadHref = await page
      .locator('.list-group-item', { hasText: uniqueDocName })
      .getByRole('link', { name: 'Unduh' })
      .getAttribute('href');
    const dlResp = await page.request.get(uniqueDownloadHref);
    expect(dlResp.status()).toBe(200);

    await cancelBookingById(page, bookingId);
  });

  test('3B-2. Unduh Lampiran Ketika Dua Peminjaman Berbeda Mengunggah Nama Berkas yang Sama (valid-document.pdf)', async ({
    visitorPage: page,
  }) => {
    const validSat = futureNonSundayDate(32, 6);

    const bookingId = await submitBookingViaForm(page, {
      picName: 'Uji Nama Berkas Kembar',
      picPhone: '08123456780',
      purpose: 'Uji Unduh Lampiran Nama Sama Antar Booking',
      slots: [{ roomId: 'ENT2', date: validSat, start: '20:00', end: '21:00' }],
      attachmentPath: fixturePath('valid-document.pdf'),
    });

    const downloadHref = await page.getByRole('link', { name: 'Unduh' }).first().getAttribute('href');
    await cancelBookingById(page, bookingId);

    const dlResp = await page.request.get(downloadHref);
    expect(dlResp.status()).toBe(200);
  });

  test('3C. Alur Lengkap Approval Checklist Kaprodi & Kalab (Partial Approval, Tolak Wajib Alasan, Reschedule, & Filter)', async ({
    visitorPage,
    kaprodiPage,
    kalabPage,
  }) => {
    test.setTimeout(120000);
    const targetSat = futureNonSundayDate(6, 6);
    const rescheduleSat = futureNonSundayDate(13, 6);
    const uniqueTag = `E2EFlow-${Date.now().toString().slice(-5)}`;
    const rejectPurpose = `Uji Penolakan Kaprodi ${uniqueTag}`;
    const mainPurpose = `Uji Partial & Reschedule ${uniqueTag}`;

    // 1. Visitor membuat Booking A (ditolak Kaprodi) & Booking B (2 ruangan: ENT1 & ENT2)
    await submitBookingViaForm(visitorPage, {
      picName: `Pemohon Tolak ${uniqueTag}`,
      picPhone: '08111222333',
      purpose: rejectPurpose,
      slots: [{ roomId: 'ADV4', date: targetSat, start: '18:00', end: '19:30' }],
    });

    const bookingMainId = await submitBookingViaForm(visitorPage, {
      picName: `Pemohon Partial ${uniqueTag}`,
      picPhone: '08111222444',
      purpose: mainPurpose,
      slots: [
        { roomId: 'ENT1', date: targetSat, start: '18:00', end: '19:30' },
        { roomId: 'ENT2', date: targetSat, start: '19:30', end: '21:00' },
      ],
    });

    // 2. Kaprodi: uji filter ruangan & pencarian di /approvals
    await kaprodiPage.goto('/approvals');
    const approvalSearch = kaprodiPage.locator('#pendingBookingsTable_filter input[type="search"]');
    await expect(approvalSearch).toBeVisible();

    await kaprodiPage.locator('#approvalRoomFilter').selectOption('ENT1');
    await expect(kaprodiPage.locator('#btnResetApprovalFilter')).toBeVisible();
    await expect(kaprodiPage.locator('#pendingBookingsTable tbody')).toContainText(mainPurpose);
    await expect(kaprodiPage.locator('#pendingBookingsTable tbody')).not.toContainText(rejectPurpose);
    await kaprodiPage.locator('#btnResetApprovalFilter').click();

    await approvalSearch.fill('XYZ_TIDAK_COCOK_999');
    await expect(kaprodiPage.locator('#pendingBookingsTable tbody')).toContainText(/Tidak ada pengajuan yang cocok/i);
    await approvalSearch.fill(uniqueTag);
    await expect(kaprodiPage.locator('#pendingBookingsTable tbody')).toContainText(rejectPurpose);
    await approvalSearch.fill('');

    // Kaprodi menolak Booking A tanpa alasan -> ditolak toast warning UI
    await openApprovalDetailByText(kaprodiPage, rejectPurpose);
    await decideApprovalChecklist(kaprodiPage, { rejectAll: true, notes: '', expectSuccess: false });
    await expectValidationRejected(kaprodiPage, /alasan penolakan/i);

    // Kaprodi menolak Booking A dengan alasan valid
    await decideApprovalChecklist(kaprodiPage, {
      rejectAll: true,
      notes: 'Bentrok kegiatan akreditasi prodi.',
      expectSuccess: true,
    });

    // Kaprodi menyetujui Booking B (semua ruangan dicentang -> diteruskan ke Kalab)
    await openApprovalDetailByText(kaprodiPage, mainPurpose);
    await decideApprovalChecklist(kaprodiPage, {
      notes: 'Disetujui tahap prodi untuk 2 ruangan.',
      expectSuccess: true,
    });

    // 3. Kalab: Partial Approval (Setujui ENT1, Tolak ENT2) — wajib alasan jika ada ruangan tidak dicentang
    await openApprovalDetailByText(kalabPage, mainPurpose);
    await decideApprovalChecklist(kalabPage, { uncheckIndices: [1], notes: '', expectSuccess: false });
    await expectValidationRejected(kalabPage, /Alasan penolakan wajib diisi/i);

    await decideApprovalChecklist(kalabPage, {
      uncheckIndices: [1],
      notes: 'Unit PC ENT2 sedang maintenance.',
      expectSuccess: true,
    });

    // 4. Visitor: uji search & filter di /bookings (reset period filter bila targetSat di luar periode aktif)
    await visitorPage.goto('/bookings');
    await visitorPage.locator('#bookingPeriodFilter').selectOption('');
    const searchInput = visitorPage.locator('#bookingsTable_filter input[type="search"]');
    await searchInput.fill('TIDAK_MUNGKIN_ADA_9999');
    await expect(visitorPage.locator('#bookingsTable tbody')).toContainText(/Tidak ada data yang cocok/i);

    await searchInput.fill(uniqueTag);
    await expect(visitorPage.locator('#bookingsTable tbody')).toContainText(mainPurpose);
    await searchInput.fill('');

    await visitorPage.locator('#bookingRoomFilter').selectOption('ENT1');
    await visitorPage.locator('#bookingStatusFilter').selectOption('2');
    await expect(visitorPage.locator('#bookingsTable tbody')).toContainText(mainPurpose);
    await expect(visitorPage.locator('#bookingsTable tbody')).not.toContainText(rejectPurpose);

    // Uji validasi kosong & reschedule Booking B
    await visitorPage.goto(`/bookings/${bookingMainId}/change`);
    await bypassHtml5Validation(visitorPage, '#changeForm');
    await visitorPage.locator('textarea[name="notes"]').fill('');
    await visitorPage.locator('#changeForm button[type="submit"]').click();
    await expectValidationRejected(visitorPage, /Alasan mengubah jadwal|Minimal pilih 1 ruangan/i);

    const rescheduledId = await rescheduleBookingViaForm(visitorPage, bookingMainId, {
      reason: 'Pembicara tamu meminta pemindahan ke minggu depan.',
      roomId: 'ENT1',
      date: rescheduleSat,
      start: '18:00',
      end: '19:30',
    });
    await expect(visitorPage.locator('.badge', { hasText: 'Menunggu Kalab' })).toBeVisible();

    // 5. Kalab menyetujui Reschedule -> status menjadi Diterima
    await openApprovalDetailByText(kalabPage, mainPurpose);
    await decideApprovalChecklist(kalabPage, {
      notes: 'Perubahan jadwal disetujui.',
      expectSuccess: true,
    });

    await visitorPage.goto(`/bookings/${rescheduledId}`);
    await expect(visitorPage.locator('.badge', { hasText: 'Diterima' })).toBeVisible();

    // Cleanup booking hasil reschedule
    await cancelBookingById(visitorPage, rescheduledId);
  });

  test('3D. Pengajuan Multi-Ruangan Berbeda pada Tanggal & Jam Mulai yang Sama (ENT1 & ENT2 pukul 19:30-21:00)', async ({
    visitorPage: page,
  }) => {
    const sameSat = futureNonSundayDate(47, 6);

    const bookingId = await submitBookingViaForm(page, {
      picName: 'Panitia Lomba Serentak',
      picPhone: '081299988877',
      purpose: 'Uji Lomba Serentak 2 Ruangan Jam Sama',
      slots: [
        { roomId: 'ENT1', date: sameSat, start: '19:30', end: '21:00' },
        { roomId: 'ENT2', date: sameSat, start: '19:30', end: '21:00' },
      ],
    });

    await expect(page.locator('.badge', { hasText: 'Menunggu Kaprodi' })).toBeVisible();
    await cancelBookingById(page, bookingId);
  });

  test('3E. Inisialisasi Pencarian & Filter DataTables pada Halaman Persetujuan (/approvals)', async ({
    kaprodiPage: page,
  }) => {
    await page.goto('/approvals');
    await expect(
      page.locator('#pendingBookingsTable_filter input[type="search"]'),
      'Tabel #pendingBookingsTable pada /approvals seharusnya menginisialisasi kotak pencarian DataTables'
    ).toBeVisible();
  });
});
