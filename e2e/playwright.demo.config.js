// @ts-check
const { defineConfig, devices } = require('@playwright/test');

/**
 * Konfigurasi Playwright KHUSUS untuk merekam video demo UAT.
 * Terpisah dari e2e/playwright.config.js (testDir: './tests') agar tidak ikut
 * terpicu saat menjalankan suite pengujian E2E utama (`npm test`).
 *
 * Cara menjalankan (dari folder e2e/):
 *   npm run demo:uat
 *
 * Override opsional melalui environment variable:
 *   BASE_URL=http://127.0.0.1:8000
 *   MAIL_INBOX_URL=http://127.0.0.1:8025
 */
module.exports = defineConfig({
  testDir: './demo',
  testMatch: /demo-uat\.spec\.js/,
  fullyParallel: false,
  retries: 0,
  workers: 1,
  timeout: 300000,
  expect: {
    timeout: 15000,
  },
  reporter: [['list']],
  outputDir: './test-results/demo-uat',
  use: {
    baseURL: process.env.BASE_URL || 'http://127.0.0.1:8000',
    viewport: { width: 1280, height: 720 },
    locale: 'id-ID',
    timezoneId: 'Asia/Jakarta',
    trace: 'off',
    screenshot: 'off',
    // Perekaman video dikelola secara eksplisit di dalam demo-uat.spec.js
    // agar pre-flight (pencarian slot kosong) tidak ikut terekam dan file
    // akhir tersimpan rapi ke e2e/videos/demo-uat/demo-uat-lab-booking.webm.
    video: 'off',
    launchOptions: {
      slowMo: 240,
    },
  },
  projects: [
    {
      name: 'demo-uat-hd',
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 1280, height: 720 },
      },
    },
  ],
});
