const { test, expect } = require('./screenshot-test');
const {
  loginAs,
  confirmAppDialog,
  bypassHtml5Validation,
  futureSundayDate,
  expectValidationRejected,
} = require('./helpers');

test.describe('2. Beranda Jadwal, Filter Kalender, Drag-to-Book, & Sesi Pertemuan Kuliah', () => {
  test('2A. Filter Kalender Tunggal, Kombinasi (Periode + Minggu + Hari + Lab), & Reset Filter', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('h1')).toContainText('Jadwal Penggunaan Ruangan Lab GWM Lantai 8');

    // Filter tunggal: pilih ruangan ADV1
    await page.locator('#scheduleRoomFilter').selectOption('ADV1');
    const headerCells = page.locator('#scheduleGridThead th.col-room');
    await expect(headerCells).toHaveCount(1);
    await expect(headerCells.first()).toContainText('ADV1');
    await expect(page.locator('#btnResetScheduleFilter')).toBeVisible();

    // Kombinasi Filter: Minggu + Hari Sabtu (6) + Ruangan PROG1
    const weekOptions = await page.locator('#scheduleWeekFilter option').all();
    if (weekOptions.length > 1) {
      const secondWeekVal = await weekOptions[1].getAttribute('value');
      await page.locator('#scheduleWeekFilter').selectOption(secondWeekVal);
    }
    await page.locator('#scheduleDayFilter').selectOption('6');
    await page.locator('#scheduleRoomFilter').selectOption('PROG1');

    await expect(headerCells).toHaveCount(1);
    await expect(headerCells.first()).toContainText('PROG1');
    await expect(page.locator('#headerScheduleDate')).toContainText('Sabtu');

    // Reset Filter mengembalikan semua ke default (seluruh ruangan aktif tampil kembali)
    await page.locator('#btnResetScheduleFilter').click();
    await expect(page.locator('#btnResetScheduleFilter')).toBeHidden();
    const resetRoomCount = await headerCells.count();
    expect(resetRoomCount).toBeGreaterThan(5);

    // Alias route /gwm-lantai8 juga harus berfungsi identik
    const aliasResp = await page.goto('/gwm-lantai8');
    expect(aliasResp.status()).toBe(200);
  });

  test('2B. Interaksi Grid Slot Kosong (Drag-to-Book Popup, Kunci Multi-Ruangan, & Slot H+2)', async ({ page }) => {
    await loginAs(page, 'visitor');
    await page.goto('/');

    // Cari minggu paling akhir di kalender agar pasti >= H+2 (bookable)
    const weekValues = await page.locator('#scheduleWeekFilter option').evaluateAll((opts) =>
      opts.map((o) => o.value)
    );
    await page.locator('#scheduleWeekFilter').selectOption(weekValues[weekValues.length - 1]);
    await page.locator('#scheduleDayFilter').selectOption('6'); // Sabtu

    const emptySlot = page.locator('#scheduleGridTbody td.empty-slot[data-bookable="1"]').first();
    if ((await emptySlot.count()) > 0) {
      await emptySlot.evaluate((el) =>
        el.scrollIntoView({ behavior: 'instant', block: 'center', inline: 'center' })
      );
      await emptySlot.dispatchEvent('mousedown', { button: 0 });
      await page.dispatchEvent('body', 'mouseup');

      const popup = page.locator('#bookingDragPopup');
      await expect(popup).toHaveClass(/show/);
      await page.captureStep('popup-blok-slot-kosong-muncul');

      // Klik "+ Tambah Ruangan" untuk mengunci ruangan pertama
      await page.locator('#btnFreezeAddRoom').click();
      await expect(page.locator('#popupFrozenContainer')).toBeVisible();

      // Klik "Konfirmasi & Ajukan" -> mengarah ke /bookings/create dengan parameter ruangan terisi
      await page.locator('#btnConfirmDragBooking').click();
      await expect(page).toHaveURL(/\/bookings\/create\?/);
    }
  });

  test('2C. Toggle Libur/Aktif & Matriks Kombinasi Override Pertemuan Kuliah (Admin/Kalab)', async ({ page }) => {
    await loginAs(page, 'admin');
    await page.goto('/');

    // Cari minggu yang memiliki sesi kuliah aktif
    const weekValues = await page.locator('#scheduleWeekFilter option').evaluateAll((opts) =>
      opts.map((o) => o.value)
    );

    let foundSession = false;
    for (const wVal of weekValues.slice(0, 6)) {
      await page.locator('#scheduleWeekFilter').selectOption(wVal);
      for (const dayVal of ['1', '2', '3', '4', '5']) {
        await page.locator('#scheduleDayFilter').selectOption(dayVal);
        const toggleCount = await page.locator('.session-toggle-input').count();
        if (toggleCount > 0) {
          foundSession = true;
          break;
        }
      }
      if (foundSession) break;
    }

    test.skip(!foundSession, 'Tidak ada jadwal kuliah ter-seed pada minggu kalender ini untuk diuji toggle/override.');

    // 1. Toggle sesi kuliah (liburkan lalu aktifkan kembali)
    const firstToggle = page.locator('.session-toggle-input').first();
    const initialChecked = await firstToggle.isChecked();
    await firstToggle.click();
    await expect(page.locator('#appToastStack .app-toast-card').last()).toBeVisible();

    // Kembalikan state toggle
    const toggledInput = page.locator('.session-toggle-input').first();
    if ((await toggledInput.isChecked()) !== initialChecked) {
      await toggledInput.click();
      await expect(page.locator('#appToastStack .app-toast-card').last()).toBeVisible();
    }

    // 2. Uji Modal Override Pertemuan Kuliah (Kombinasi Negatif & Positif)
    const editBtn = page.locator('button[data-bs-target="#overrideSessionModal"]').first();
    await editBtn.click();
    const modal = page.locator('#overrideSessionModal');
    await expect(modal).toBeVisible();

    // Negatif A: Jam mulai diisi tapi jam selesai dikosongkan
    await modal.locator('#overrideStartTime').fill('19:00');
    await modal.locator('#overrideEndTime').fill('');
    await modal.locator('button[type="submit"]:not([name="clear_override"])').click();
    await expectValidationRejected(page, /Jam mulai dan jam selesai harus diisi bersamaan/i);

    // Negatif B: Jam selesai <= jam mulai
    await page.locator('button[data-bs-target="#overrideSessionModal"]').first().click();
    await expect(modal).toBeVisible();
    await modal.locator('#overrideStartTime').fill('20:00');
    await modal.locator('#overrideEndTime').fill('19:00');
    await modal.locator('button[type="submit"]:not([name="clear_override"])').click();
    await expectValidationRejected(page, /Jam selesai harus lebih besar dari jam mulai/i);

    // Negatif C: Pindah ke hari Minggu
    await page.locator('button[data-bs-target="#overrideSessionModal"]').first().click();
    await expect(modal).toBeVisible();
    await bypassHtml5Validation(page, '#overrideSessionForm');
    // Pilih hari Minggu yang masih di dalam tahun periode
    await modal.locator('#overrideSessionDate').fill('2026-10-18'); // Minggu
    await modal.locator('#overrideStartTime').fill('');
    await modal.locator('#overrideEndTime').fill('');
    await modal.locator('button[type="submit"]:not([name="clear_override"])').click();
    await expectValidationRejected(page, /Minggu|rentang periode/i);

    // Negatif D: Catatan melebihi 100 karakter
    await page.locator('button[data-bs-target="#overrideSessionModal"]').first().click();
    await expect(modal).toBeVisible();
    await bypassHtml5Validation(page, '#overrideSessionForm');
    await modal.locator('#overrideNote').fill('X'.repeat(115));
    await modal.locator('button[type="submit"]:not([name="clear_override"])').click();
    await expectValidationRejected(page, /Catatan maksimal 100 karakter/i);

    // Positif: Override catatan saja (tanpa memindah jam agar tidak bentrok dengan jadwal lain) lalu Reset Override pada schedule_id yang sama
    const targetEditBtn = page.locator('button[data-bs-target="#overrideSessionModal"]').first();
    const schedId = await targetEditBtn.getAttribute('data-schedule-id');
    const weekNo = await targetEditBtn.getAttribute('data-week-no');

    await targetEditBtn.click();
    await expect(modal).toBeVisible();
    await modal.locator('#overrideRoomId').selectOption('');
    await modal.locator('#overrideStartTime').fill('');
    await modal.locator('#overrideEndTime').fill('');
    await modal.locator('#overrideNote').fill('Catatan E2E Override');
    await modal.locator('button[type="submit"]:not([name="clear_override"])').click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil disimpan/i);

    // Reset Override kembali ke jadwal induk menggunakan selector schedule_id & week_no yang sama
    const sameSessionBtn = page
      .locator(`button[data-bs-target="#overrideSessionModal"][data-schedule-id="${schedId}"][data-week-no="${weekNo}"]`)
      .first();
    await sameSessionBtn.evaluate((el) =>
      el.scrollIntoView({ behavior: 'instant', block: 'center', inline: 'center' })
    );
    await page.captureStep('sel-jadwal-setelah-override-disimpan');

    await sameSessionBtn.click();
    await expect(modal).toBeVisible();
    await modal.locator('#btnResetOverride').click();
    await confirmAppDialog(page);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil direset/i);
    await sameSessionBtn.evaluate((el) =>
      el.scrollIntoView({ behavior: 'instant', block: 'center', inline: 'center' })
    );
    await page.captureStep('sel-jadwal-setelah-reset-override');
  });
});
