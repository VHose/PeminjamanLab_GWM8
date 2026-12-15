const path = require('path');
const fs = require('fs');
const crypto = require('crypto');
const { expect } = require('@playwright/test');

const FIXTURES_DIR = path.resolve(__dirname, '..', 'fixtures');
const LARAVEL_LOG_PATH = path.resolve(__dirname, '..', '..', 'storage', 'logs', 'laravel.log');

/**
 * Konfigurasi akun pengujian (dapat di-override melalui environment variable atau test-accounts.json).
 */
function loadAccounts() {
  const customConfigPath = path.resolve(__dirname, '..', 'test-accounts.json');
  let custom = {};
  if (fs.existsSync(customConfigPath)) {
    try {
      custom = JSON.parse(fs.readFileSync(customConfigPath, 'utf8'));
    } catch (_) {}
  }

  return {
    admin: {
      email: process.env.E2E_ADMIN_EMAIL || custom.admin?.email || 'admin@example.com',
      password: process.env.E2E_ADMIN_PASSWORD || custom.admin?.password || 'password123',
      name: 'Admin',
    },
    kalab: {
      email: process.env.E2E_KALAB_EMAIL || custom.kalab?.email || 'kalab@example.com',
      password: process.env.E2E_KALAB_PASSWORD || custom.kalab?.password || 'password123',
      name: 'Kepala Lab',
    },
    kaprodi: {
      email: process.env.E2E_KAPRODI_EMAIL || custom.kaprodi?.email || 'kaprodi@example.com',
      password: process.env.E2E_KAPRODI_PASSWORD || custom.kaprodi?.password || 'password123',
      name: 'Kepala Program Studi',
    },
    staflab: {
      email: process.env.E2E_STAFLAB_EMAIL || custom.staflab?.email || 'staflab@example.com',
      password: process.env.E2E_STAFLAB_PASSWORD || custom.staflab?.password || 'password123',
      name: 'Staf Lab',
    },
    dosen: {
      email: process.env.E2E_DOSEN_EMAIL || custom.dosen?.email || 'dosen@example.com',
      password: process.env.E2E_DOSEN_PASSWORD || custom.dosen?.password || 'DOSENDOSEN',
      name: 'Dosen',
    },
    visitor: {
      email: process.env.E2E_VISITOR_EMAIL || custom.visitor?.email || 'visitor@example.com',
      password: process.env.E2E_VISITOR_PASSWORD || custom.visitor?.password || 'password123',
      name: 'Valentino Hose',
    },
  };
}

const ACCOUNTS = loadAccounts();

function fixturePath(filename) {
  return path.join(FIXTURES_DIR, filename);
}

/**
 * Mencari file custom (misal jadwal kuliah asli / daftar staf asli yang dilampirkan user di fixtures/)
 * dengan fallback otomatis ke file sampel generator jika tidak ada file custom.
 */
function resolveCustomOrSampleFixture(ext, excludePrefixes, fallbackFilename) {
  if (fs.existsSync(FIXTURES_DIR)) {
    const files = fs.readdirSync(FIXTURES_DIR);
    const customFile = files.find((f) => {
      const lower = f.toLowerCase();
      if (!lower.endsWith(ext.toLowerCase())) return false;
      return !excludePrefixes.some((prefix) => lower.startsWith(prefix));
    });
    if (customFile) {
      return path.join(FIXTURES_DIR, customFile);
    }
  }
  return path.join(FIXTURES_DIR, fallbackFilename);
}

function resolveScheduleXlsx() {
  return resolveCustomOrSampleFixture(
    '.xlsx',
    ['schedule-sample', 'staff-', 'oversized-', 'invalid-'],
    'schedule-sample.xlsx'
  );
}

function resolveScheduleCsv() {
  return resolveCustomOrSampleFixture(
    '.csv',
    ['schedule-sample', 'schedule-nonlab', 'staff-', 'oversized-', 'invalid-'],
    'schedule-sample.csv'
  );
}

function resolveStaffCsv() {
  return resolveCustomOrSampleFixture(
    '.csv',
    ['schedule-', 'staff-valid', 'staff-malformed', 'oversized-', 'invalid-'],
    'staff-valid.csv'
  );
}

/**
 * Login melalui UI /login dan memastikan redirect berhasil ke beranda / tujuan.
 */
async function loginAs(page, roleKey) {
  const acc = ACCOUNTS[roleKey];
  if (!acc) {
    throw new Error(`Unknown roleKey: ${roleKey}`);
  }
  await page.goto('/login');
  await page.locator('#emailInput').fill(acc.email);
  await page.locator('#passwordInput').fill(acc.password);
  await page.locator('#loginForm button[type="submit"]').click();
  await expect(page).not.toHaveURL(/\/login$/);
}

/**
 * Logout melalui tombol dropdown sidebar (atau form logout di halaman verifikasi).
 */
async function logout(page) {
  const sidebarLogoutBtn = page.locator('aside.sidebar form[action$="/logout"] button[type="submit"]');
  if ((await sidebarLogoutBtn.count()) > 0) {
    const dropdownToggle = page.locator('aside.sidebar .dropdown-toggle').last();
    if (await dropdownToggle.isVisible()) {
      await dropdownToggle.click();
    }
    await sidebarLogoutBtn.first().click();
    await expect(page.locator('a[href$="/login"]').first()).toBeVisible();
    return;
  }

  const anyLogoutBtn = page.locator('form[action$="/logout"] button[type="submit"]').first();
  if ((await anyLogoutBtn.count()) > 0) {
    await anyLogoutBtn.click();
    await expect(page.locator('a[href$="/login"]').first()).toBeVisible();
  }
}

/**
 * Klik tombol konfirmasi "Ya, Lanjutkan" pada custom dialog #appToastStack [role="alertdialog"].
 */
async function confirmAppDialog(page) {
  const dialog = page.locator('#appToastStack [role="alertdialog"]').last();
  await expect(dialog).toBeVisible();
  await dialog.locator('button', { hasText: 'Ya, Lanjutkan' }).click();
}

/**
 * Matikan atribut validasi HTML5 pada form agar pengujian kombinasi negative case
 * juga terverifikasi penuh hingga validasi backend Laravel.
 */
async function bypassHtml5Validation(page, formSelector = 'form') {
  await page.evaluate((sel) => {
    document.querySelectorAll(sel).forEach((form) => {
      form.setAttribute('novalidate', 'novalidate');
      form.querySelectorAll('[maxlength],[minlength],[min],[max],[required]').forEach((el) => {
        el.removeAttribute('maxlength');
        el.removeAttribute('minlength');
        el.removeAttribute('min');
        el.removeAttribute('max');
        el.removeAttribute('required');
      });
    });
  }, formSelector);
}

/**
 * Menghasilkan tanggal masa depan (YYYY-MM-DD) yang bukan hari Minggu (>= H+minDays).
 */
function futureNonSundayDate(minDaysAhead = 4, targetIsoDay = null) {
  const d = new Date();
  d.setHours(12, 0, 0, 0);
  d.setDate(d.getDate() + minDaysAhead);

  while (true) {
    const jsDay = d.getDay(); // 0 = Sunday, 1 = Monday ... 6 = Saturday
    if (targetIsoDay !== null) {
      const iso = jsDay === 0 ? 7 : jsDay;
      if (iso === targetIsoDay) break;
    } else if (jsDay !== 0) {
      break;
    }
    d.setDate(d.getDate() + 1);
  }

  const yyyy = d.getFullYear();
  const mm = String(d.getMonth() + 1).padStart(2, '0');
  const dd = String(d.getDate()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}`;
}

/**
 * Menghasilkan tanggal hari Minggu terdekat di masa depan (>= H+3) untuk negative test hari Minggu.
 */
function futureSundayDate(minDaysAhead = 3) {
  const d = new Date();
  d.setHours(12, 0, 0, 0);
  d.setDate(d.getDate() + minDaysAhead);
  while (d.getDay() !== 0) {
    d.setDate(d.getDate() + 1);
  }
  const yyyy = d.getFullYear();
  const mm = String(d.getMonth() + 1).padStart(2, '0');
  const dd = String(d.getDate()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}`;
}

/**
 * Memastikan halaman merender pesan error (baik di toast kanan bawah, invalid-feedback, maupun alert).
 */
async function expectValidationRejected(page, expectedTextRegex = null) {
  const errorLocators = page.locator(
    '#appToastStack .app-toast-card.toast-danger, #appToastStack .app-toast-card.toast-warning, .invalid-feedback, .alert-danger'
  );
  await expect(errorLocators.first()).toBeVisible();
  if (expectedTextRegex) {
    const allText = (await errorLocators.allInnerTexts()).join(' | ');
    expect(allText).toMatch(expectedTextRegex);
  }
}

/**
 * Mengambil tautan verifikasi email bertanda tangan terbaru untuk alamat email tertentu
 * dari storage/logs/laravel.log (digunakan saat MAIL_MAILER=log pada suite E2E).
 */
function findEmailVerificationUrlFromLog(email) {
  if (!fs.existsSync(LARAVEL_LOG_PATH)) {
    throw new Error(`Log Laravel tidak ditemukan di ${LARAVEL_LOG_PATH}`);
  }

  const emailHash = crypto
    .createHash('sha1')
    .update(String(email).trim().toLowerCase())
    .digest('hex');

  const stat = fs.statSync(LARAVEL_LOG_PATH);
  const readBytes = Math.min(stat.size, 512 * 1024);
  const buf = Buffer.alloc(readBytes);
  const fd = fs.openSync(LARAVEL_LOG_PATH, 'r');
  try {
    fs.readSync(fd, buf, 0, readBytes, stat.size - readBytes);
  } finally {
    fs.closeSync(fd);
  }

  const content = buf.toString('utf8');
  const pattern = new RegExp(
    `https?:\\/\\/[^\\s"'<>\\])]+\\/email\\/verify\\/[^\\/\\s]+\\/${emailHash}\\?expires=\\d+&(?:amp;)?signature=[0-9a-f]+`,
    'gi'
  );
  const matches = content.match(pattern);
  if (!matches || matches.length === 0) {
    throw new Error(`Tautan verifikasi email untuk ${email} (hash ${emailHash}) tidak ditemukan di laravel.log`);
  }

  return matches[matches.length - 1].replace(/&amp;/g, '&');
}

module.exports = {
  ACCOUNTS,
  FIXTURES_DIR,
  fixturePath,
  resolveScheduleXlsx,
  resolveScheduleCsv,
  resolveStaffCsv,
  loginAs,
  logout,
  confirmAppDialog,
  bypassHtml5Validation,
  futureNonSundayDate,
  futureSundayDate,
  expectValidationRejected,
  findEmailVerificationUrlFromLog,
};
