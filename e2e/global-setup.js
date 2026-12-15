const fs = require('fs');
const { E2E_AUTH_DIR } = require('./e2e-env');

/**
 * Global Setup Playwright E2E:
 * Memastikan direktori `e2e/.auth/` bersih sebelum proyek `setup` membuat ulang storageState per role.
 * Catatan: pembersihan & seeding SQLite (`database/e2e-testing.sqlite`) serta folder upload terisolasi
 * dilakukan oleh `scripts/start-e2e-server.js` SEBELUM `php artisan serve` menyala agar bebas EBUSY di Windows.
 */
module.exports = async function globalSetup() {
  try {
    fs.rmSync(E2E_AUTH_DIR, { recursive: true, force: true });
  } catch (_) {}
  fs.mkdirSync(E2E_AUTH_DIR, { recursive: true });
};
