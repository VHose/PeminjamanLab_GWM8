const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { ACCOUNTS, FIXTURES_DIR } = require('./helpers');

// Folder khusus untuk menampung hasil video percobaan peminjaman ruangan lab
const VIDEO_OUTPUT_DIR = path.resolve(__dirname, '..', 'videos', 'percobaan-peminjaman-ruangan');

/**
 * Cari berkas "Surat Pemberitahuan" (termasuk variasi penulisan "Surat Pembertihauan.pdf") di folder e2e/fixtures.
 */
function resolveSuratPemberitahuanFixture() {
  if (!fs.existsSync(FIXTURES_DIR)) {
    throw new Error(`Folder fixtures tidak ditemukan: ${FIXTURES_DIR}`);
  }
  const files = fs.readdirSync(FIXTURES_DIR);
  const match = files.find((f) => /surat\s*pember/i.test(f));
  if (!match) {
    throw new Error(`Berkas Surat Pemberitahuan tidak ditemukan di ${FIXTURES_DIR}`);
  }
  return path.join(FIXTURES_DIR, match);
}

/**
 * Script init pada setiap halaman untuk menggambar kursor panah realistis,
 * efek lingkaran klik (ripple), dan menjaga posisi kursor terakhir antar perpindahan halaman.
 */
function installVisualCursorInitScript(context) {
  return context.addInitScript(() => {
    const STORAGE_POS_KEY = '__pw_demo_cursor_pos';

    function bootCursor() {
      if (document.getElementById('__pw_visual_cursor')) return;

      const style = document.createElement('style');
      style.textContent = `
        #__pw_visual_cursor {
          position: fixed;
          top: 0;
          left: 0;
          width: 28px;
          height: 28px;
          pointer-events: none;
          z-index: 2147483647;
          transform: translate(-2px, -2px);
          transition: transform 0.04s linear;
          filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.35));
        }
        #__pw_visual_cursor.is-pressing svg {
          transform: scale(0.86);
        }
        #__pw_visual_cursor svg {
          width: 28px;
          height: 28px;
          transition: transform 0.08s ease;
          transform-origin: 4px 4px;
        }
        .__pw_click_ripple {
          position: fixed;
          width: 34px;
          height: 34px;
          margin-left: -17px;
          margin-top: -17px;
          border-radius: 50%;
          border: 3px solid #2563eb;
          background: rgba(37, 99, 235, 0.18);
          pointer-events: none;
          z-index: 2147483646;
          animation: __pw_ripple_anim 0.5s ease-out forwards;
        }
        @keyframes __pw_ripple_anim {
          0% { transform: scale(0.35); opacity: 1; }
          100% { transform: scale(1.65); opacity: 0; }
        }
        .__pw_active_target {
          box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.38) !important;
          transition: box-shadow 0.18s ease !important;
        }
      `;
      document.head.appendChild(style);

      const cursor = document.createElement('div');
      cursor.id = '__pw_visual_cursor';
      cursor.innerHTML = `
        <svg viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
          <path d="M4 3L12.5 23.5L15.6 15.8L23.5 13L4 3Z" fill="#111827" stroke="#FFFFFF" stroke-width="2" stroke-linejoin="round"/>
        </svg>
      `;
      document.body.appendChild(cursor);

      let saved = { x: 680, y: 400 };
      try {
        const raw = sessionStorage.getItem(STORAGE_POS_KEY);
        if (raw) saved = JSON.parse(raw);
      } catch (_) {}

      cursor.style.transform = `translate(${saved.x - 4}px, ${saved.y - 3}px)`;

      document.addEventListener(
        'mousemove',
        (e) => {
          cursor.style.transform = `translate(${e.clientX - 4}px, ${e.clientY - 3}px)`;
          try {
            sessionStorage.setItem(STORAGE_POS_KEY, JSON.stringify({ x: e.clientX, y: e.clientY }));
          } catch (_) {}
        },
        { passive: true, capture: true }
      );

      document.addEventListener(
        'mousedown',
        (e) => {
          cursor.classList.add('is-pressing');
          const ripple = document.createElement('div');
          ripple.className = '__pw_click_ripple';
          ripple.style.left = `${e.clientX}px`;
          ripple.style.top = `${e.clientY}px`;
          document.body.appendChild(ripple);
          setTimeout(() => ripple.remove(), 520);
        },
        { passive: true, capture: true }
      );

      document.addEventListener(
        'mouseup',
        () => {
          cursor.classList.remove('is-pressing');
        },
        { passive: true, capture: true }
      );
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', bootCursor);
    } else {
      bootCursor();
    }
  });
}

/**
 * Helper state posisi kursor di sisi Node agar gerakan antar elemen halus (interpolasi kurva).
 */
function createCursorController(page) {
  let curX = 680;
  let curY = 400;

  async function ensureVisibleSmooth(locator) {
    const first = locator.first();
    await first.waitFor({ state: 'visible', timeout: 10000 });
    const needsScroll = await first.evaluate((el) => {
      if (el.closest('aside.sidebar') || el.closest('#appToastStack') || el.closest('#bookingDragPopup')) {
        return false;
      }
      const r = el.getBoundingClientRect();
      return r.top < 80 || r.bottom > window.innerHeight - 80 || r.left < 0 || r.right > window.innerWidth;
    });

    if (needsScroll) {
      await first.evaluate((el) => {
        el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
      });
      await page.waitForTimeout(450);
    }
  }

  async function moveTo(locator, steps = 22, offsetRatioX = 0.5, offsetRatioY = 0.5) {
    const first = locator.first();
    await ensureVisibleSmooth(first);
    const box = await first.boundingBox();
    if (!box) return null;

    const targetX = box.x + box.width * offsetRatioX;
    const targetY = box.y + box.height * offsetRatioY;

    for (let i = 1; i <= steps; i++) {
      const t = i / steps;
      // Ease-in-out cubic agar gerakan kursor terasa natural seperti tangan manusia
      const ease = t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
      const nx = curX + (targetX - curX) * ease;
      const ny = curY + (targetY - curY) * ease;
      await page.mouse.move(nx, ny);
      await page.waitForTimeout(14);
    }
    curX = targetX;
    curY = targetY;
    return box;
  }

  async function click(locator, pauseBeforeClick = 220, pauseAfterClick = 380) {
    const first = locator.first();
    await moveTo(first, 22);
    await page.waitForTimeout(pauseBeforeClick);
    await page.mouse.down();
    await page.waitForTimeout(95);
    await page.mouse.up();
    await page.waitForTimeout(pauseAfterClick);
  }

  async function type(locator, text, charDelay = 36) {
    const first = locator.first();
    await click(first, 180, 150);
    await first.evaluate((el) => el.classList.add('__pw_active_target')).catch(() => {});
    await first.fill('');
    await first.pressSequentially(text, { delay: charDelay });
    await page.waitForTimeout(260);
    await first.evaluate((el) => el.classList.remove('__pw_active_target')).catch(() => {});
  }

  async function select(locator, value) {
    const first = locator.first();
    await moveTo(first, 20);
    await first.evaluate((el) => el.classList.add('__pw_active_target')).catch(() => {});
    await page.waitForTimeout(180);
    await page.mouse.down();
    await page.waitForTimeout(80);
    await page.mouse.up();
    await first.selectOption(value);
    await page.waitForTimeout(420);
    await first.evaluate((el) => el.classList.remove('__pw_active_target')).catch(() => {});
  }

  async function upload(locator, filePath) {
    const first = locator.first();
    await moveTo(first, 22, 0.18, 0.5);
    await first.evaluate((el) => el.classList.add('__pw_active_target')).catch(() => {});
    await page.waitForTimeout(220);
    await page.mouse.down();
    await page.waitForTimeout(90);
    await page.mouse.up();
    await first.setInputFiles(filePath);
    await page.waitForTimeout(500);
    await first.evaluate((el) => el.classList.remove('__pw_active_target')).catch(() => {});
  }

  async function dragSlots(startLocator, endLocator) {
    const first = startLocator.first();
    const last = endLocator.first();
    await ensureVisibleSmooth(first);

    await moveTo(first, 24);
    await page.waitForTimeout(280);
    await page.mouse.down();
    await page.waitForTimeout(220);

    const endBox = await last.boundingBox();
    if (endBox) {
      const targetX = endBox.x + endBox.width / 2;
      const targetY = endBox.y + endBox.height / 2;
      const steps = 20;
      for (let i = 1; i <= steps; i++) {
        const t = i / steps;
        const nx = curX + (targetX - curX) * t;
        const ny = curY + (targetY - curY) * t;
        await page.mouse.move(nx, ny);
        await page.waitForTimeout(28);
      }
      curX = targetX;
      curY = targetY;
    }

    await page.waitForTimeout(300);
    await page.mouse.up();
    await page.waitForTimeout(400);
  }

  return { moveTo, click, type, select, upload, dragSlots };
}

/**
 * Cari slot kosong >= H+2 pada periode aktif secara cepat di context terpisah (tanpa direkam),
 * supaya saat video mulai direkam tidak ada kedipan pencarian minggu/hari sama sekali.
 */
async function findAvailableSlotBeforeRecording(browser, baseURL) {
  const ctx = await browser.newContext({ baseURL, locale: 'id-ID', timezoneId: 'Asia/Jakarta' });
  const p = await ctx.newPage();
  try {
    await p.goto('/login');
    await p.locator('#emailInput').fill('seezycoba@gmail.com');
    await p.locator('#passwordInput').fill('asdfqwer');
    await p.locator('#loginForm button[type="submit"]').click();
    await expect(p.locator('#scheduleGridTable')).toBeVisible();

    const weekValues = await p.locator('#scheduleWeekFilter option').evaluateAll((opts) =>
      opts.map((o) => o.value)
    );
    const currentWeekVal = await p.locator('#scheduleWeekFilter').inputValue();
    const startPos = Math.max(0, weekValues.indexOf(currentWeekVal));
    const candidateWeeks = weekValues.slice(startPos);

    const slotRanges = [
      { startIdx: 2, endIdx: 5, start: '08:00', end: '10:00' },
      { startIdx: 6, endIdx: 9, start: '10:00', end: '12:00' },
      { startIdx: 12, endIdx: 15, start: '13:00', end: '15:00' },
    ];

    for (const wk of candidateWeeks) {
      await p.locator('#scheduleWeekFilter').selectOption(wk);
      for (const dayVal of ['6', '5', '4', '3', '2', '1']) {
        await p.locator('#scheduleDayFilter').selectOption(dayVal);
        const found = await p.evaluate((ranges) => {
          const roomOrder = ['ADV1', 'ADV2', 'ADV3', 'ADV4', 'PROG1', 'PROG2', 'DB'];
          for (const roomId of roomOrder) {
            for (const rg of ranges) {
              let ok = true;
              let dateStr = '';
              for (let idx = rg.startIdx; idx <= rg.endIdx; idx++) {
                const td = document.querySelector(
                  `#scheduleGridTable td.empty-slot[data-bookable="1"][data-room-id="${roomId}"][data-slot-idx="${idx}"]`
                );
                if (!td || td.classList.contains('locked-drag-slot')) {
                  ok = false;
                  break;
                }
                dateStr = td.getAttribute('data-date') || dateStr;
              }
              if (ok && dateStr) {
                return { roomId, dateStr, ...rg };
              }
            }
          }
          return null;
        }, slotRanges);

        if (found) {
          return { weekVal: wk, dayVal, ...found };
        }
      }
    }
    return null;
  } finally {
    await ctx.close();
  }
}

async function loginWithCursor(page, cursor, email, password) {
  await page.goto('/login');
  await page.waitForTimeout(450);
  await cursor.type(page.locator('#emailInput'), email, 32);
  await cursor.type(page.locator('#passwordInput'), password, 38);
  await cursor.click(page.locator('#loginForm button[type="submit"]'), 220, 500);
  await expect(page).not.toHaveURL(/\/login$/);
  await page.waitForTimeout(600);
}

async function logoutWithCursor(page, cursor) {
  const dropdownToggle = page.locator('aside.sidebar .dropdown-toggle').last();
  await cursor.click(dropdownToggle, 200, 350);
  const logoutBtn = page.locator('aside.sidebar form[action$="/logout"] button[type="submit"]').first();
  await cursor.click(logoutBtn, 200, 500);
  await expect(page.locator('a[href$="/login"]').first()).toBeVisible();
  await page.waitForTimeout(500);
}

test.describe('Video Percobaan Peminjaman Ruangan Lab (Dengan Animasi Kursor & Efek Klik)', () => {
  test('Simulasi penuh peminjaman oleh seezycoba@gmail.com + Surat Pemberitahuan -> ACC Kaprodi & Kalab -> tampil di Jadwal', async ({
    browser,
  }) => {
    test.setTimeout(240000);
    const baseURL = process.env.BASE_URL || 'http://127.0.0.1:8000';

    const suratFilePath = resolveSuratPemberitahuanFixture();
    const suratFileName = path.basename(suratFilePath);

    // Pra-cari slot kosong sebelum mulai merekam agar video bersih tanpa pencarian acak
    const chosenSlot = await findAvailableSlotBeforeRecording(browser, baseURL);
    expect(chosenSlot, 'Harus tersedia slot kosong >= H+2 pada periode aktif').not.toBeNull();

    // Siapkan folder khusus video percobaan
    fs.mkdirSync(VIDEO_OUTPUT_DIR, { recursive: true });
    const tempVideoDir = path.join(VIDEO_OUTPUT_DIR, '.tmp-recording');
    fs.rmSync(tempVideoDir, { recursive: true, force: true });
    fs.mkdirSync(tempVideoDir, { recursive: true });

    const context = await browser.newContext({
      baseURL,
      viewport: { width: 1366, height: 820 },
      locale: 'id-ID',
      timezoneId: 'Asia/Jakarta',
      recordVideo: {
        dir: tempVideoDir,
        size: { width: 1366, height: 820 },
      },
    });

    await installVisualCursorInitScript(context);

    const page = await context.newPage();
    const cursor = createCursorController(page);
    const videoRef = page.video();

    try {
      // =========================================================================
      // 1. Login sebagai akun Visitor: seezycoba@gmail.com (password: "asdfqwer")
      // =========================================================================
      await loginWithCursor(page, cursor, 'seezycoba@gmail.com', 'asdfqwer');
      await expect(page.locator('#scheduleGridTable')).toBeVisible();

      // =========================================================================
      // 2. Pilih Minggu & Hari pada Jadwal, lalu Drag Blok Jam Kosong
      // =========================================================================
      await page.evaluate(() => {
        const filterCard = document.getElementById('schedulePeriodFilter')?.closest('.card');
        if (filterCard) {
          const y = filterCard.getBoundingClientRect().top + window.scrollY - 12;
          window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
        }
      });
      await page.waitForTimeout(600);

      const activeWeekNow = await page.locator('#scheduleWeekFilter').inputValue();
      if (activeWeekNow !== chosenSlot.weekVal) {
        await cursor.select(page.locator('#scheduleWeekFilter'), chosenSlot.weekVal);
      }
      const activeDayNow = await page.locator('#scheduleDayFilter').inputValue();
      if (activeDayNow !== chosenSlot.dayVal) {
        await cursor.select(page.locator('#scheduleDayFilter'), chosenSlot.dayVal);
      }
      await page.waitForTimeout(600);

      const firstCell = page.locator(
        `#scheduleGridTable td.empty-slot[data-room-id="${chosenSlot.roomId}"][data-slot-idx="${chosenSlot.startIdx}"]`
      );
      const lastCell = page.locator(
        `#scheduleGridTable td.empty-slot[data-room-id="${chosenSlot.roomId}"][data-slot-idx="${chosenSlot.endIdx}"]`
      );

      await cursor.dragSlots(firstCell, lastCell);
      await expect(page.locator('#bookingDragPopup')).toHaveClass(/show/);
      await page.waitForTimeout(900);

      await cursor.click(page.locator('#btnConfirmDragBooking'), 250, 600);
      await expect(page).toHaveURL(/\/bookings\/create/);

      // =========================================================================
      // 3. Isi Form Pengajuan Peminjaman & Unggah "Surat Pemberitahuan"
      // =========================================================================
      await cursor.type(page.locator('input[name="pic_phone"]'), '081234567890', 34);
      await cursor.type(
        page.locator('textarea[name="purpose"]'),
        `Kegiatan Praktikum Mandiri & Sosialisasi Lab ${chosenSlot.roomId}`,
        26
      );

      await cursor.upload(page.locator('#attachments'), suratFilePath);
      await expect(page.locator('#fileListPreview')).toContainText(suratFileName);
      await cursor.moveTo(page.locator('#fileListPreview'), 14);
      await page.waitForTimeout(800);

      // Scroll ke pratinjau jadwal hijau lalu klik tombol Kirim Pengajuan Peminjaman
      await page.locator('#previewSection').evaluate((el) => {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
      });
      await page.waitForTimeout(700);
      await expect(page.locator('#btnSubmit')).toBeEnabled();

      await cursor.click(page.locator('#btnSubmit'), 280, 700);
      await expect(page).toHaveURL(/\/bookings\/(\d+)$/);
      const bookingId = page.url().match(/\/bookings\/(\d+)$/)[1];

      // Tunjukkan Detail Peminjaman (#bookingId) beserta berkas Surat Pemberitahuan
      await expect(page.locator('main')).toContainText('Menunggu Kaprodi');
      await expect(page.locator('main')).toContainText(suratFileName);
      await cursor.moveTo(page.locator('main .badge', { hasText: 'Menunggu Kaprodi' }), 16);
      await page.waitForTimeout(700);
      await cursor.moveTo(page.locator('main', { hasText: suratFileName }).locator('.list-group-item').first(), 16);
      await page.waitForTimeout(800);

      // Klik "Kembali ke Daftar" untuk memperlihatkan baris di Riwayat Peminjaman
      await cursor.click(page.locator('a', { hasText: 'Kembali ke Daftar' }), 220, 600);
      await expect(page.locator('#bookingsTable tbody')).toContainText(`#${bookingId}`);
      await cursor.moveTo(page.locator('#bookingsTable tbody tr', { hasText: `#${bookingId}` }).first(), 16);
      await page.waitForTimeout(900);

      await logoutWithCursor(page, cursor);

      // =========================================================================
      // 4. Login sebagai Kepala Program Studi -> Setujui Pengajuan (#bookingId)
      // =========================================================================
      await loginWithCursor(page, cursor, ACCOUNTS.kaprodi.email, ACCOUNTS.kaprodi.password);
      await cursor.click(page.locator('aside.sidebar a[href$="/approvals"]'), 220, 600);
      await expect(page).toHaveURL(/\/approvals/);

      const kaprodiSearch = page.locator('#pendingBookingsTable_filter input[type="search"]');
      if ((await kaprodiSearch.count()) > 0) {
        await cursor.type(kaprodiSearch, `#${bookingId}`, 40);
      }

      const kaprodiRow = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${bookingId}` }).first();
      await expect(kaprodiRow).toBeVisible();
      await cursor.click(kaprodiRow.locator('button', { hasText: 'Setujui (Lanjut ke Kalab)' }), 260, 400);

      const confirmDialog = page.locator('#appToastStack [role="alertdialog"]').last();
      await expect(confirmDialog).toBeVisible();
      await cursor.click(confirmDialog.locator('button', { hasText: 'Ya, Lanjutkan' }), 260, 700);
      await expect(page.locator('#appToastStack .toast-success')).toContainText(/Keputusan Kaprodi berhasil disimpan/i);
      await page.waitForTimeout(800);

      await logoutWithCursor(page, cursor);

      // =========================================================================
      // 5. Login sebagai Kepala Laboratorium -> Setujui Ruangan (#bookingId)
      // =========================================================================
      await loginWithCursor(page, cursor, ACCOUNTS.kalab.email, ACCOUNTS.kalab.password);
      await cursor.click(page.locator('aside.sidebar a[href$="/approvals"]'), 220, 600);
      await expect(page).toHaveURL(/\/approvals/);

      const kalabSearch = page.locator('#pendingBookingsTable_filter input[type="search"]');
      if ((await kalabSearch.count()) > 0) {
        await cursor.type(kalabSearch, `#${bookingId}`, 40);
      }

      const kalabRow = page.locator('#pendingBookingsTable tbody tr', { hasText: `#${bookingId}` }).first();
      await expect(kalabRow).toBeVisible();
      await cursor.click(kalabRow.locator('button', { hasText: 'Setujui' }).first(), 260, 700);
      await expect(page.locator('#appToastStack .toast-success')).toContainText(/Keputusan untuk ruangan berhasil disimpan/i);
      await page.waitForTimeout(800);

      await logoutWithCursor(page, cursor);

      // =========================================================================
      // 6. Login kembali sebagai seezycoba@gmail.com -> Verifikasi Disetujui & Jadwal
      // =========================================================================
      await loginWithCursor(page, cursor, 'seezycoba@gmail.com', 'asdfqwer');

      // 6a. Buka Riwayat Peminjaman (/bookings) -> tunjukkan status hijau "Disetujui"
      await cursor.click(page.locator('aside.sidebar a[href$="/bookings"]'), 220, 600);
      await expect(page).toHaveURL(/\/bookings$/);
      const approvedRow = page.locator('#bookingsTable tbody tr', { hasText: `#${bookingId}` }).first();
      await expect(approvedRow).toBeVisible();
      await expect(approvedRow).toContainText('Disetujui');
      await cursor.moveTo(approvedRow.locator('.badge', { hasText: 'Disetujui' }), 18);
      await page.waitForTimeout(1400);

      // 6b. Buka Jadwal & Denah (/), pilih Minggu & Hari terkait, lalu tunjukkan sel yang disetujui
      await cursor.click(page.locator('aside.sidebar a', { hasText: 'Jadwal & Denah' }), 220, 600);
      await expect(page.locator('#scheduleGridTable')).toBeVisible();

      await page.evaluate(() => {
        const filterCard = document.getElementById('schedulePeriodFilter')?.closest('.card');
        if (filterCard) {
          const y = filterCard.getBoundingClientRect().top + window.scrollY - 12;
          window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
        }
      });
      await page.waitForTimeout(500);

      if ((await page.locator('#scheduleWeekFilter').inputValue()) !== chosenSlot.weekVal) {
        await cursor.select(page.locator('#scheduleWeekFilter'), chosenSlot.weekVal);
      }
      if ((await page.locator('#scheduleDayFilter').inputValue()) !== chosenSlot.dayVal) {
        await cursor.select(page.locator('#scheduleDayFilter'), chosenSlot.dayVal);
      }
      await page.waitForTimeout(500);

      const approvedGridCell = page
        .locator('#scheduleGridTbody td', {
          hasText: `${chosenSlot.start} - ${chosenSlot.end}`,
        })
        .filter({ hasText: /Peminjaman oleh/i })
        .first();

      await expect(approvedGridCell).toBeVisible();
      await cursor.moveTo(approvedGridCell, 24);
      await approvedGridCell.evaluate((el) => {
        el.style.outline = '3px solid #2563eb';
        el.style.outlineOffset = '-3px';
      });
      await page.waitForTimeout(3000);
    } finally {
      await context.close();
    }

    // Simpan berkas video dengan nama bersih di folder khusus VIDEO_OUTPUT_DIR
    if (videoRef) {
      const finalVideoPath = path.join(VIDEO_OUTPUT_DIR, 'video-percobaan-peminjaman-seezycoba.webm');
      if (fs.existsSync(finalVideoPath)) {
        fs.unlinkSync(finalVideoPath);
      }
      await videoRef.saveAs(finalVideoPath);
      fs.rmSync(tempVideoDir, { recursive: true, force: true });
      expect(fs.existsSync(finalVideoPath)).toBeTruthy();
    }
  });
});
