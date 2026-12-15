const { test, expect } = require('../fixtures/role-fixtures');
const {
  fixturePath,
  bypassHtml5Validation,
  futureNonSundayDate,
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

test.describe('6. Alur Inti Lintas Role, Bentrok Jadwal, Staf Lab, & Matriks RBAC', () => {
  test('6A. Happy Path Lintas Role (Visitor -> Kaprodi -> Kalab -> Grid Jadwal & Log Audit)', async ({
    visitorPage,
    kaprodiPage,
    kalabPage,
  }) => {
    const tag = `CoreHP-${Date.now().toString().slice(-5)}`;
    const picName = `HMIF Core ${tag}`;
    const purpose = `Pelatihan Arsitektur Web ${tag}`;
    // Ambil tanggal Sabtu (>= H+2, di dalam periode aktif) langsung dari dropdown minggu aktif di `/`
    await visitorPage.goto('/');
    await expect(visitorPage.locator('#scheduleGridTable')).toBeVisible();
    const activeWeekValue = await visitorPage.locator('#scheduleWeekFilter').inputValue();
    await visitorPage.locator('#scheduleDayFilter').selectOption('6');
    const firstBookableCell = visitorPage.locator('#scheduleGridTbody td.empty-slot[data-bookable="1"]').first();
    await expect(firstBookableCell).toBeVisible();
    const targetDate = await firstBookableCell.getAttribute('data-date');

    // 1. Visitor mengajukan peminjaman + unggah lampiran PDF
    const bookingId = await submitBookingViaForm(visitorPage, {
      picName,
      picPhone: '081298761234',
      purpose,
      slots: [{ roomId: 'PROG1', date: targetDate, start: '09:00', end: '11:00' }],
      attachmentPath: fixturePath('valid-document.pdf'),
    });

    await expect(visitorPage.locator('.badge.fs-6', { hasText: 'Menunggu Kaprodi' })).toBeVisible();
    await expect(visitorPage.locator('.list-group-item')).toContainText('valid-document.pdf');

    // 2. Kaprodi meninjau detail & menyetujui tahap 1
    await openApprovalDetailByText(kaprodiPage, purpose);
    await expect(kaprodiPage.locator('.list-group-item')).toContainText('valid-document.pdf');
    await decideApprovalChecklist(kaprodiPage, {
      notes: 'Disetujui Kaprodi untuk pelatihan mahasiswa.',
      expectSuccess: true,
    });

    // 3. Kepala Lab melihat antrean masuk tahap 2 & memberikan persetujuan final
    await openApprovalDetailByText(kalabPage, purpose);
    await expect(kalabPage.locator('.badge.fs-6', { hasText: 'Menunggu Kalab' })).toBeVisible();
    await decideApprovalChecklist(kalabPage, {
      notes: 'Disetujui Kepala Lab. Koordinasi dengan staf 15 menit sebelumnya.',
      expectSuccess: true,
    });

    // 4. Verifikasi blok peminjaman langsung tampil pada halaman jadwal utama (/) untuk minggu & hari tersebut
    await kalabPage.goto(`/?week=${activeWeekValue}&day=6`);
    await expect(kalabPage.locator('#scheduleGridTable')).toBeVisible();
    await expect(kalabPage.locator('#scheduleGridTbody')).toContainText(picName);

    // 5. Verifikasi Riwayat Peminjaman (Visitor) & Log Audit (Kalab)
    await visitorPage.goto('/bookings');
    await visitorPage.locator('#bookingPeriodFilter').selectOption('');
    const historyRow = visitorPage.locator('#bookingsTable tbody tr', { hasText: purpose }).first();
    await expect(historyRow).toBeVisible();
    await expect(historyRow).toContainText('Diterima');

    await kalabPage.goto('/logs');
    await expect(kalabPage.locator('#logsTable tbody')).toContainText(`#${bookingId}`);

    // Cleanup slot agar deterministik
    await cancelBookingById(visitorPage, bookingId);
  });

  test('6B. Deteksi Bentrok Jadwal (Frontend & Backend) serta Negative Case Penolakan Tanpa Alasan', async ({
    visitorPage,
    kaprodiPage,
    kalabPage,
    staflabPage,
  }) => {
    const tag = `Conflict-${Date.now().toString().slice(-5)}`;
    const conflictDate = futureNonSundayDate(12, 6);
    const approvedPurpose = `Workshop Terjadwal ${tag}`;
    const rejectPurpose = `Pengajuan Ditolak ${tag}`;

    // 1. Buat slot terisi yang sudah berstatus Diterima (Staf Lab auto-approved -> cepat & deterministik)
    const approvedId = await submitBookingViaForm(staflabPage, {
      picName: `Staf Pengelola ${tag}`,
      picPhone: '081277770001',
      purpose: approvedPurpose,
      slots: [{ roomId: 'ADV2', date: conflictDate, start: '10:00', end: '12:00' }],
    });
    await expect(staflabPage.locator('.badge', { hasText: 'Diterima' })).toBeVisible();

    // 2. Visitor mencoba meminjam ruangan & jam beririsan (11:00-13:00) -> frontend menandai Jadwal Bentrok & disable submit
    await visitorPage.goto('/bookings/create');
    await visitorPage.locator('input[name="pic_name"]').fill(`Pemohon Bentrok ${tag}`);
    await visitorPage.locator('input[name="pic_phone"]').fill('081277770002');
    await visitorPage.locator('textarea[name="purpose"]').fill(`Coba Bentrok ${tag}`);

    await fillSlotItem(visitorPage, visitorPage.locator('.slot-item').first(), {
      roomId: 'ADV2',
      date: conflictDate,
      start: '11:00',
      end: '13:00',
    });

    await expect(visitorPage.locator('#previewTablesContainer')).toContainText(/Jadwal Bentrok|Bentrok dengan jadwal/i);
    await expect(visitorPage.locator('#btnSubmit')).toBeDisabled();

    // Paksa submit lewat bypass client-side untuk memastikan backend juga menolak bentrok
    await visitorPage.evaluate(() => {
      const btn = document.getElementById('btnSubmit');
      if (btn) btn.disabled = false;
      const form = document.getElementById('bookingForm');
      if (form) form.submit();
    });
    await expectValidationRejected(visitorPage, /sudah terisi|bentrok/i);

    // 3. Negative case: Kaprodi menolak pengajuan tanpa mengisi alasan wajib
    const rejectId = await submitBookingViaForm(visitorPage, {
      picName: `Pemohon Uji Tolak ${tag}`,
      picPhone: '081277770003',
      purpose: rejectPurpose,
      slots: [{ roomId: 'ADV3', date: conflictDate, start: '14:00', end: '16:00' }],
    });

    await openApprovalDetailByText(kaprodiPage, rejectPurpose);
    await decideApprovalChecklist(kaprodiPage, { rejectAll: true, notes: '', expectSuccess: false });
    await expectValidationRejected(kaprodiPage, /alasan penolakan/i);

    // Tolak dengan alasan valid -> alasan muncul pada detail booking peminjam
    await decideApprovalChecklist(kaprodiPage, {
      rejectAll: true,
      notes: 'Jadwal bersamaan dengan perawatan perangkat laboratorium.',
      expectSuccess: true,
    });

    await visitorPage.goto(`/bookings/${rejectId}`);
    await expect(visitorPage.locator('.badge.fs-6', { hasText: 'Ditolak' })).toBeVisible();
    await expect(visitorPage.locator('main')).toContainText('perawatan perangkat laboratorium');

    // Cleanup slot Staf Lab
    await cancelBookingById(staflabPage, approvedId);
  });

  test('6C. Alur Staf Lab (Direct Booking & Toggle Sesi Kuliah), Reschedule, dan Pembatalan Mandiri', async ({
    staflabPage,
    visitorPage,
    kaprodiPage,
    kalabPage,
  }) => {
    const tag = `StafResched-${Date.now().toString().slice(-5)}`;
    const dateInitial = futureNonSundayDate(19, 6);
    const dateMoved = futureNonSundayDate(26, 6);

    // 1. Staf Lab mengajukan peminjaman -> langsung Diterima tanpa menunggu Kaprodi/Kalab
    const stafBookingId = await submitBookingViaForm(staflabPage, {
      picName: `Staf Lab ${tag}`,
      picPhone: '081255551111',
      purpose: `Pemeliharaan Perangkat Lunak ${tag}`,
      slots: [{ roomId: 'DB', date: dateInitial, start: '08:00', end: '10:00' }],
    });
    await expect(staflabPage.locator('.badge', { hasText: 'Diterima' })).toBeVisible();

    // 2. Staf Lab dapat meliburkan & mengaktifkan kembali 1 sesi kuliah pada grid utama
    await staflabPage.goto('/');
    await expect(staflabPage.locator('#scheduleGridTable')).toBeVisible();
    const firstSwitch = staflabPage.locator('.session-toggle-input').first();
    if ((await firstSwitch.count()) > 0) {
      const initialChecked = await firstSwitch.isChecked();
      await Promise.all([
        staflabPage.waitForResponse((resp) => resp.url().includes('/toggle') && resp.status() === 200),
        firstSwitch.click(),
      ]);
      await expect(staflabPage.locator('#appToastStack .toast-success').last()).toBeVisible();

      // Kembalikan ke status semula agar jadwal tetap bersih
      const updatedSwitch = staflabPage.locator('.session-toggle-input').first();
      if ((await updatedSwitch.isChecked()) !== initialChecked) {
        await Promise.all([
          staflabPage.waitForResponse((resp) => resp.url().includes('/toggle') && resp.status() === 200),
          updatedSwitch.click(),
        ]);
      }
    }

    // 3. Visitor buat booking -> disetujui Kaprodi & Kalab -> Reschedule langsung Menunggu Kalab -> Batal mandiri
    const purpose = `Kegiatan Reschedule ${tag}`;
    const visitorBookingId = await submitBookingViaForm(visitorPage, {
      picName: `Peminjam Reschedule ${tag}`,
      picPhone: '081255552222',
      purpose,
      slots: [{ roomId: 'INT1', date: dateInitial, start: '13:00', end: '15:00' }],
    });

    await openApprovalDetailByText(kaprodiPage, purpose);
    await decideApprovalChecklist(kaprodiPage, { notes: 'Disetujui prodi.', expectSuccess: true });
    await openApprovalDetailByText(kalabPage, purpose);
    await decideApprovalChecklist(kalabPage, { notes: 'Disetujui kalab.', expectSuccess: true });

    const movedId = await rescheduleBookingViaForm(visitorPage, visitorBookingId, {
      reason: 'Penyesuaian kapasitas peserta dan jadwal narasumber.',
      roomId: 'INT2',
      date: dateMoved,
      start: '13:00',
      end: '15:00',
    });
    await expect(visitorPage.locator('.badge', { hasText: 'Menunggu Kalab' })).toBeVisible();

    // Pembatalan mandiri oleh pemilik + cleanup booking staf
    await cancelBookingById(visitorPage, movedId);
    await cancelBookingById(staflabPage, stafBookingId);
  });

  test('6D. Matriks Proteksi Hak Akses (RBAC) Lintas Semua 6 Role', async ({
    guestPage,
    visitorPage,
    dosenPage,
    staflabPage,
    kaprodiPage,
    kalabPage,
  }) => {
    // 1. Guest wajib diarahkan ke /login pada seluruh halaman terproteksi
    for (const url of ['/bookings', '/approvals', '/logs', '/admin/users', '/admin/periods', '/admin/master/rooms']) {
      await guestPage.goto(url);
      await expect(guestPage, `Guest mengakses ${url} seharusnya diarahkan ke /login`).toHaveURL(/\/login$/);
    }

    // 2. Matriks route terlarang (HTTP 403) dan route diizinkan (HTTP 200) per role
    const roleChecks = [
      {
        name: 'Visitor',
        page: visitorPage,
        allowed: ['/bookings', '/bookings/create'],
        forbidden: ['/approvals', '/logs', '/admin/users', '/admin/periods', '/admin/master/rooms', '/admin/schedules/import'],
      },
      {
        name: 'Dosen',
        page: dosenPage,
        allowed: ['/bookings', '/bookings/create'],
        forbidden: ['/approvals', '/logs', '/admin/users', '/admin/periods', '/admin/master/rooms', '/admin/schedules/import'],
      },
      {
        name: 'Staf_Lab',
        page: staflabPage,
        allowed: ['/bookings', '/logs', '/admin/users'],
        forbidden: ['/approvals', '/admin/periods', '/admin/master/rooms', '/admin/schedules/import'],
      },
      {
        name: 'Kepala_Prodi',
        page: kaprodiPage,
        allowed: ['/bookings', '/approvals', '/logs'],
        forbidden: ['/admin/users', '/admin/periods', '/admin/master/rooms', '/admin/schedules/import'],
      },
      {
        name: 'Kepala_Lab',
        page: kalabPage,
        allowed: ['/bookings', '/approvals', '/logs', '/admin/users', '/admin/schedules/import'],
        forbidden: ['/admin/periods', '/admin/master/rooms'],
      },
    ];

    for (const check of roleChecks) {
      for (const allowedUrl of check.allowed) {
        const resp = await check.page.goto(allowedUrl);
        expect(resp.status(), `${check.name} seharusnya diizinkan (200) di ${allowedUrl}`).toBe(200);
      }
      for (const forbiddenUrl of check.forbidden) {
        const resp = await check.page.goto(forbiddenUrl);
        expect(resp.status(), `${check.name} seharusnya ditolak (403) di ${forbiddenUrl}`).toBe(403);
      }
    }
  });
});
