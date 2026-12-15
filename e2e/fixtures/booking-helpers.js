const { expect } = require('@playwright/test');
const { confirmAppDialog } = require('../tests/helpers');

/**
 * Mengisi satu baris `.slot-item` pada form /bookings/create atau /bookings/{id}/change
 * dengan menunggu response `/availability` secara deterministik (tanpa `waitForTimeout`).
 */
async function fillSlotItem(page, slotItem, { roomId, date, start, end }, isChangeForm = false) {
  const roomSelect = slotItem.locator('.room-select');
  const dateInput = slotItem.locator('.date-input');
  const startSelect = slotItem.locator('.start-time-select');
  const endSelect = slotItem.locator('.end-time-select');

  await roomSelect.selectOption(roomId);
  await Promise.all([
    page.waitForResponse(
      (resp) => resp.url().includes('/availability') && resp.status() === 200,
      { timeout: 10000 }
    ),
    dateInput.fill(date),
  ]);

  await expect(startSelect).toBeEnabled();
  await expect(startSelect.locator(`option[value="${start}"]`)).toBeAttached();
  await startSelect.selectOption(start);

  if (isChangeForm) {
    await expect(endSelect).toBeEnabled();
  }
  await expect(endSelect.locator(`option[value="${end}"]`)).toBeAttached();
  await endSelect.selectOption(end);
}

/**
 * Mengajukan peminjaman baru melalui UI `/bookings/create` dan mengembalikan ID booking baru.
 */
async function submitBookingViaForm(
  page,
  { picName, picPhone = '081298765432', purpose, slots, attachmentPath = null }
) {
  await page.goto('/bookings/create');
  await page.locator('input[name="pic_name"]').fill(picName);
  await page.locator('input[name="pic_phone"]').fill(picPhone);
  await page.locator('textarea[name="purpose"]').fill(purpose);

  if (attachmentPath) {
    await page.locator('#attachments').setInputFiles(attachmentPath);
    await expect(page.locator('#fileListPreview')).not.toBeEmpty();
  }

  for (let i = 0; i < slots.length; i++) {
    if (i > 0) {
      await page.locator('#btnAddSlot').click();
    }
    const item = page.locator('.slot-item').nth(i);
    await fillSlotItem(page, item, slots[i], false);
  }

  await expect(page.locator('#btnSubmit')).toBeEnabled();
  await page.locator('#btnSubmit').click();
  await expect(page).toHaveURL(/\/bookings\/(\d+)$/);

  const match = page.url().match(/\/bookings\/(\d+)$/);
  return match[1];
}

/**
 * Membuka halaman detail persetujuan dari `/approvals` berdasarkan teks tujuan atau nama pemohon.
 */
async function openApprovalDetailByText(page, rowSearchText) {
  await page.goto('/approvals');
  await expect(page.locator('#pendingBookingsTable')).toBeVisible();

  const row = page.locator('#pendingBookingsTable tbody tr', { hasText: rowSearchText }).first();
  await expect(row).toBeVisible();
  await row.getByRole('link', { name: 'Detail & Proses' }).click();
  await expect(page).toHaveURL(/\/bookings\/\d+$/);
}

/**
 * Memproses checklist persetujuan Kaprodi atau Kalab pada halaman `/bookings/{id}`.
 * Mendukung approve semua, partial approval (`uncheckIndices`), dan tolak semua (`rejectAll`).
 */
async function decideApprovalChecklist(
  page,
  { uncheckIndices = [], rejectAll = false, notes = '', expectSuccess = true } = {}
) {
  const form = page.locator('#approvalChecklistForm');
  await expect(form).toBeVisible();

  if (notes !== '') {
    await page.locator('#approvalNotesInput').fill(notes);
  }

  if (rejectAll) {
    await page.locator('#btnRejectAllChecklist').click();
  } else {
    for (const idx of uncheckIndices) {
      const cb = form.locator('.room-approve-checkbox').nth(idx);
      if (await cb.isChecked()) {
        await cb.uncheck();
      }
    }
    await page.locator('#btnSubmitChecklist').click();
  }

  if (expectSuccess) {
    await expect(page).toHaveURL(/\/approvals/);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil disimpan/i);
  }
}

/**
 * Mengajukan perubahan jadwal / pindah ruangan pada `/bookings/{id}/change`.
 */
async function rescheduleBookingViaForm(page, bookingId, { reason, roomId, date, start, end }) {
  await page.goto(`/bookings/${bookingId}/change`);
  await expect(page.getByRole('heading', { name: /Pengajuan Perubahan Jadwal/i })).toBeVisible();

  await page.locator('textarea[name="notes"]').fill(reason);
  const slotItem = page.locator('.slot-item').first();
  await fillSlotItem(page, slotItem, { roomId, date, start, end }, true);

  await expect(page.locator('#previewTablesContainer')).toContainText('Jadwal Pengganti');
  await page.locator('#changeForm button[type="submit"]').click();
  await expect(page).toHaveURL(/\/bookings\/(\d+)$/);

  return page.url().match(/\/bookings\/(\d+)$/)[1];
}

/**
 * Membatalkan peminjaman melalui tombol Batalkan Peminjaman pada `/bookings/{id}` (juga berguna untuk cleanup).
 */
async function cancelBookingById(page, bookingId) {
  await page.goto(`/bookings/${bookingId}`);
  const cancelBtn = page.locator('form[action$="/cancel"] button[type="submit"]');
  if ((await cancelBtn.count()) > 0 && (await cancelBtn.isVisible())) {
    await cancelBtn.click();
    await confirmAppDialog(page);
    await expect(page.locator('.badge', { hasText: 'Dibatalkan' }).first()).toBeVisible();
  }
}

module.exports = {
  fillSlotItem,
  submitBookingViaForm,
  openApprovalDetailByText,
  decideApprovalChecklist,
  rescheduleBookingViaForm,
  cancelBookingById,
};
