const { test, expect } = require('../fixtures/role-fixtures');
const {
  submitBookingViaForm,
  openApprovalDetailByText,
  decideApprovalChecklist,
  rescheduleBookingViaForm,
  cancelBookingById,
} = require('../fixtures/booking-helpers');

test.describe('7. Verifikasi Peningkatan Pasca-UAT (Pending Drag, Sticky, Denah Interaktif, Mobile Agenda, Safe Reschedule, Kalender, Laporan)', () => {
  test('7A. Antrean Multi-Pending ("1 Pending Peminjaman" -> "2 Pending Peminjaman") & Tetap Dapat Di-Drag di Grid', async ({
    visitorPage,
    dosenPage,
  }) => {
    const tag = `PendDrag-${Date.now().toString().slice(-5)}`;

    // Ambil tanggal Sabtu yang bookable di periode aktif dari grid beranda
    await visitorPage.goto('/');
    await expect(visitorPage.locator('#scheduleGridTable')).toBeVisible();
    const weekValues = await visitorPage.locator('#scheduleWeekFilter option').evaluateAll((opts) =>
      opts.map((o) => o.value)
    );
    const targetWeek = weekValues[weekValues.length - 2] || weekValues[weekValues.length - 1];
    await visitorPage.locator('#scheduleWeekFilter').selectOption(targetWeek);
    await visitorPage.locator('#scheduleDayFilter').selectOption('6');

    const firstCell = visitorPage.locator('#scheduleGridTbody td.empty-slot[data-bookable="1"][data-room-id="ENT2"]').first();
    await expect(firstCell).toBeVisible();
    const targetDate = await firstCell.getAttribute('data-date');

    // 1. Visitor mengajukan pending pertama di ENT2 10:00-12:00
    const b1Id = await submitBookingViaForm(visitorPage, {
      picName: `Antrean Satu ${tag}`,
      picPhone: '081210001001',
      purpose: `Pending Pertama ${tag}`,
      slots: [{ roomId: 'ENT2', date: targetDate, start: '10:00', end: '12:00' }],
    });

    await visitorPage.goto(`/?week=${targetWeek}&day=6`);
    const slot1030 = visitorPage.locator('#scheduleGridTbody td.pending-slot.empty-slot[data-room-id="ENT2"][data-slot-idx="7"]');
    await expect(slot1030).toBeVisible();
    await expect(slot1030).toHaveAttribute('data-bookable', '1');
    await expect(slot1030).toHaveAttribute('data-pending-count', '1');
    await expect(visitorPage.locator('#scheduleGridTbody')).toContainText('1 Pending Peminjaman');

    // 2. Pastikan slot yang sudah berstatus pending TETAP BISA DI-DRAG (mulai dari 10:30 sampai 12:30 -> melintasi pending & kosong)
    const slot1200 = visitorPage.locator('#scheduleGridTbody td.empty-slot[data-room-id="ENT2"][data-slot-idx="10"]');
    await slot1030.evaluate((el) => el.scrollIntoView({ behavior: 'instant', block: 'center', inline: 'center' }));
    await slot1030.dispatchEvent('mousedown', { button: 0 });
    await slot1200.dispatchEvent('mouseover');
    await visitorPage.dispatchEvent('body', 'mouseup');

    await expect(visitorPage.locator('#bookingDragPopup')).toHaveClass(/show/);
    await expect(visitorPage.locator('#popupDragTime')).toContainText('10:30 - 12:30');
    await expect(visitorPage.locator('#popupPendingNotice')).toBeVisible();
    await expect(visitorPage.locator('#popupPendingNotice')).toContainText(/1 pending peminjaman/i);

    // 3. Dosen mengajukan pending kedua di hari Sabtu (harus lewat approval -> PENDING_KAPRODI) beririsan 11:00-13:00
    const b2Id = await submitBookingViaForm(dosenPage, {
      picName: `Antrean Dua ${tag}`,
      picPhone: '081210001002',
      purpose: `Pending Kedua ${tag}`,
      slots: [{ roomId: 'ENT2', date: targetDate, start: '11:00', end: '13:00' }],
    });

    // Kembali ke beranda -> irisan 11:00-12:00 (slotIdx 8 & 9) harus menampilkan "2 Pending Peminjaman" dan tetap bookable
    await visitorPage.goto(`/?week=${targetWeek}&day=6`);
    const slot1100 = visitorPage.locator('#scheduleGridTbody td.pending-slot.empty-slot[data-room-id="ENT2"][data-slot-idx="8"]');
    await expect(slot1100).toHaveAttribute('data-pending-count', '2');
    await expect(slot1100).toHaveAttribute('data-bookable', '1');
    await expect(visitorPage.locator('#scheduleGridTbody')).toContainText('2 Pending Peminjaman');

    // Drag lagi di atas sel "2 Pending Peminjaman" untuk memastikan interaksi drag tidak pernah terblokir
    await slot1100.evaluate((el) => el.scrollIntoView({ behavior: 'instant', block: 'center', inline: 'center' }));
    await slot1100.dispatchEvent('mousedown', { button: 0 });
    await visitorPage.dispatchEvent('body', 'mouseup');
    await expect(visitorPage.locator('#bookingDragPopup')).toHaveClass(/show/);
    await expect(visitorPage.locator('#popupPendingNotice')).toContainText(/2 pending peminjaman/i);

    // Cleanup kedua pengajuan
    await cancelBookingById(visitorPage, b1Id);
    await cancelBookingById(dosenPage, b2Id);
  });

  test('7B. Denah Interaktif (Klik Langsung Sorot Kolom, Panah Collapse), Sticky Header/Legend, & Agenda Mobile Otomatis (390x844)', async ({
    guestPage: page,
  }) => {
    await page.goto('/');
    await expect(page.locator('#floorplanCard')).toBeVisible();

    // 1. Pastikan elemen yang sudah disederhanakan tidak tampil (tanpa inspector 3 tombol, label putih SVG, pil status, & tombol ganti tampilan)
    await expect(page.locator('#floorplanRoomInspector')).toHaveCount(0);
    await expect(page.locator('.floorplan-room-tag-bg')).toHaveCount(0);
    await expect(page.locator('.floorplan-legend-pill')).toHaveCount(0);
    await expect(page.locator('#btnViewGrid')).toHaveCount(0);
    await expect(page.locator('#btnViewAgenda')).toHaveCount(0);

    // 2. Klik langsung ruang PROG1 pada SVG denah -> langsung menyorot kolom PROG1 di tabel jadwal
    const prog1Zone = page.locator('.floorplan-room-zone[data-floorplan-room="PROG1"]');
    await expect(prog1Zone).toBeVisible();
    await prog1Zone.click();
    await expect(page.locator('#scheduleGridThead th[data-room-col="PROG1"]')).toHaveClass(/col-room-highlight/);

    // 3. Tombol panah atas/bawah untuk sembunyikan & tampilkan denah
    const toggleBtn = page.locator('#btnToggleFloorplan');
    await expect(toggleBtn).toHaveAttribute('aria-expanded', 'true');
    await toggleBtn.click();
    await expect(page.locator('#floorplanCollapseBody')).toBeHidden();
    await expect(toggleBtn).toHaveAttribute('aria-expanded', 'false');
    await expect(toggleBtn).toHaveClass(/is-collapsed/);
    await toggleBtn.click();
    await expect(page.locator('#floorplanCollapseBody')).toBeVisible();
    await expect(toggleBtn).toHaveAttribute('aria-expanded', 'true');

    // 4. Verifikasi CSS Sticky Header, Sticky Kolom Jam, & Sticky Legend aktif
    const stickyMetrics = await page.evaluate(() => {
      const thRoom = document.querySelector('#scheduleGridThead th.col-room');
      const thJam = document.querySelector('#scheduleGridThead th.col-jam');
      const legend = document.getElementById('scheduleStickyLegend');
      return {
        thRoomPos: thRoom ? getComputedStyle(thRoom).position : '',
        thJamPos: thJam ? getComputedStyle(thJam).position : '',
        legendPos: legend ? getComputedStyle(legend).position : '',
      };
    });
    expect(stickyMetrics.thRoomPos).toBe('sticky');
    expect(stickyMetrics.thJamPos).toBe('sticky');
    expect(stickyMetrics.legendPos).toBe('sticky');

    // 5. Responsivitas Mobile (390x844): langsung otomatis berubah menjadi Daftar Agenda tanpa tombol manual & tanpa overflow horizontal
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.locator('#scheduleAgendaContainer')).toBeVisible();
    await expect(page.locator('#scheduleGridViewWrap')).toBeHidden();
    await expect(page.locator('.schedule-agenda-card').first()).toBeVisible();

    const hasHorizontalOverflow = await page.evaluate(() => {
      return document.documentElement.scrollWidth > window.innerWidth + 2;
    });
    expect(hasHorizontalOverflow).toBe(false);

    // Kembali ke ukuran desktop -> otomatis kembali menampilkan Tabel Grid
    await page.setViewportSize({ width: 1280, height: 800 });
    await expect(page.locator('#scheduleGridViewWrap')).toBeVisible();
    await expect(page.locator('#scheduleAgendaContainer')).toBeHidden();
  });

  test('7C. Format Input Tanggal Indonesia, Safe Reschedule, Google Calendar (Tanpa .ics), & Ekspor Laporan Excel/PDF', async ({
    visitorPage,
    kaprodiPage,
    kalabPage,
  }) => {
    const tag = `SafeRes-${Date.now().toString().slice(-5)}`;
    await visitorPage.goto('/');
    const weekValues = await visitorPage.locator('#scheduleWeekFilter option').evaluateAll((opts) =>
      opts.map((o) => o.value)
    );
    const weekA = weekValues[weekValues.length - 2] || weekValues[weekValues.length - 1];
    const weekB = weekValues[weekValues.length - 1];
    await visitorPage.locator('#scheduleWeekFilter').selectOption(weekA);
    await visitorPage.locator('#scheduleDayFilter').selectOption('6');
    const dateOld = await visitorPage.locator('#scheduleGridTbody td.empty-slot[data-bookable="1"]').first().getAttribute('data-date');

    await visitorPage.locator('#scheduleWeekFilter').selectOption(weekB);
    await visitorPage.locator('#scheduleDayFilter').selectOption('6');
    const dateNew = await visitorPage.locator('#scheduleGridTbody td.empty-slot[data-bookable="1"]').first().getAttribute('data-date');

    // 1. Cek kejelasan teks opsional & format tampilan tanggal Bahasa Indonesia pada input /bookings/create
    await visitorPage.goto('/bookings/create');
    await expect(visitorPage.locator('main')).toContainText('Opsional (Tidak Wajib)');
    await expect(visitorPage.locator('main')).toContainText('Tidak wajib diisi untuk seluruh peran');

    const firstDateInput = visitorPage.locator('input[name="slots[0][date]"]');
    await firstDateInput.fill('2026-12-16');
    await expect(visitorPage.locator('.slot-item').first().locator('.id-date-overlay')).toHaveText('Rabu, 16 Desember 2026');

    // Menambah ruangan baru tidak boleh membocorkan teks tanggal dari ruangan pertama
    await visitorPage.locator('#btnAddSlot').click();
    await expect(visitorPage.locator('.slot-item').nth(1).locator('.id-date-overlay')).toHaveText('');

    // 2. Buat & setujui booking awal di PROG2 (cek badge Mode Persetujuan tidak ada)
    const purpose = `Uji Aman Reschedule ${tag}`;
    const parentId = await submitBookingViaForm(visitorPage, {
      picName: `Pemohon Aman ${tag}`,
      picPhone: '081233344455',
      purpose,
      slots: [{ roomId: 'PROG2', date: dateOld, start: '15:00', end: '17:00' }],
    });

    await openApprovalDetailByText(kaprodiPage, purpose);
    await expect(kaprodiPage.locator('main')).not.toContainText('Mode Persetujuan Kaprodi (Checklist Ruangan)');
    await decideApprovalChecklist(kaprodiPage, { notes: 'OK Kaprodi', expectSuccess: true });
    await openApprovalDetailByText(kalabPage, purpose);
    await expect(kalabPage.locator('main')).not.toContainText('Mode Persetujuan Kepala Lab (Checklist Ruangan)');
    await decideApprovalChecklist(kalabPage, { notes: 'OK Kalab', expectSuccess: true });

    // 3. Verifikasi tombol + Google Calendar tetap ada & fitur unduh .ics sudah dihapus
    await visitorPage.goto(`/bookings/${parentId}`);
    await expect(visitorPage.locator('#btnDownloadIcs')).toHaveCount(0);
    await expect(visitorPage.locator('a[href*="calendar.google.com/calendar/render"]').first()).toBeVisible();

    const icsResp = await visitorPage.request.get(`/bookings/${parentId}/calendar.ics`);
    expect(icsResp.status()).toBe(404);

    // 4. Ajukan pindah ruangan ke INT1 -> Kalab MENOLAK -> Pastikan booking asal tetap Diterima!
    const rejectedChildId = await rescheduleBookingViaForm(visitorPage, parentId, {
      reason: 'Mencoba pindah ke INT1',
      roomId: 'INT1',
      date: dateNew,
      start: '15:00',
      end: '17:00',
    });
    expect(rejectedChildId).not.toBe(parentId);
    await expect(visitorPage.locator('.badge', { hasText: 'Menunggu Kalab' })).toBeVisible();

    await openApprovalDetailByText(kalabPage, purpose);
    await decideApprovalChecklist(kalabPage, { rejectAll: true, notes: 'INT1 dipakai kegiatan lain.', expectSuccess: true });

    // Parent tetap Diterima, child berstatus Ditolak
    await visitorPage.goto(`/bookings/${parentId}`);
    await expect(visitorPage.locator('.badge.fs-6', { hasText: 'Diterima' })).toBeVisible();
    await visitorPage.goto(`/bookings/${rejectedChildId}`);
    await expect(visitorPage.locator('.badge.fs-6', { hasText: 'Ditolak' })).toBeVisible();

    // 5. Kalab mengakses Laporan Penggunaan Ruangan, Pratinjau Cetak PDF, dan Ekspor Excel (Poin #13)
    await kalabPage.goto('/admin/reports/usage');
    await expect(kalabPage.locator('h1')).toContainText('Laporan Penggunaan Ruangan Lab');
    await expect(kalabPage.locator('#btnExportUsageExcel')).toBeVisible();
    await expect(kalabPage.locator('#btnPrintUsagePdf')).toBeVisible();

    const excelHref = await kalabPage.locator('#btnExportUsageExcel').getAttribute('href');
    const excelResp = await kalabPage.request.get(excelHref);
    expect(excelResp.status()).toBe(200);
    expect(excelResp.headers()['content-type']).toContain('spreadsheetml.sheet');

    const printHref = await kalabPage.locator('#btnPrintUsagePdf').getAttribute('href');
    await kalabPage.goto(printHref);
    await expect(kalabPage.locator('h1')).toContainText('Laporan Rekapitulasi Penggunaan Ruangan');

    // Visitor dilarang mengakses laporan (403)
    const deniedResp = await visitorPage.goto('/admin/reports/usage');
    expect(deniedResp.status()).toBe(403);

    // Cleanup booking awal
    await cancelBookingById(visitorPage, parentId);
  });
});
