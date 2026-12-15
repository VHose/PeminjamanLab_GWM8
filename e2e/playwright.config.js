// @ts-check
const { defineConfig, devices } = require('@playwright/test');
const { E2E_BASE_URL, E2E_PORT, IS_EXTERNAL_BASE_URL } = require('./e2e-env');

/**
 * Konfigurasi Playwright E2E Fungsional (terpisah sepenuhnya dari `playwright.demo.config.js`).
 *
 * Isolasi default (tanpa env BASE_URL):
 * - Menjalankan `scripts/start-e2e-server.js` yang menyiapkan SQLite bersih (`database/e2e-testing.sqlite`),
 *   storage upload terisolasi (`storage/framework/testing/e2e-uploads`), dan server Laravel di port 8009.
 * - Menggunakan `workers: 1` dan `fullyParallel: false` agar aman dari SQLITE_BUSY di Windows.
 *
 * Untuk mengarahkan ke server eksternal (misal staging), set `BASE_URL=http://127.0.0.1:8000`.
 */
module.exports = defineConfig({
  testDir: './tests',
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: 0,
  workers: 1,
  timeout: 120000,
  expect: {
    timeout: 10000,
  },
  globalSetup: require.resolve('./global-setup.js'),
  globalTeardown: require.resolve('./global-teardown.js'),
  reporter: [
    ['list'],
    ['html', { outputFolder: 'playwright-report', open: 'never' }],
    ['json', { outputFile: 'test-results/results.json' }],
  ],
  use: {
    baseURL: E2E_BASE_URL,
    viewport: { width: 1366, height: 820 },
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'off',
    locale: 'id-ID',
    timezoneId: 'Asia/Jakarta',
  },
  ...(IS_EXTERNAL_BASE_URL
    ? {}
    : {
        webServer: {
          command: 'node scripts/start-e2e-server.js',
          port: E2E_PORT,
          reuseExistingServer: false,
          timeout: 120000,
          stdout: 'pipe',
          stderr: 'pipe',
        },
      }),
  projects: [
    {
      name: 'setup',
      testMatch: /auth\.setup\.js/,
    },
    {
      name: 'chromium',
      dependencies: ['setup'],
      testIgnore: /auth\.setup\.js/,
      use: { ...devices['Desktop Chrome'], viewport: { width: 1366, height: 820 } },
    },
  ],
});
