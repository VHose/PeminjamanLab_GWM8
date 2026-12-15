const base = require('@playwright/test');
const { authStatePath } = require('../e2e-env');

/**
 * Custom Playwright fixtures berbasis `storageState` per role.
 *
 * ATURAN WAJIB (Laravel server-side session):
 * - DILARANG memanggil `logout()` pada fixture halaman shared-auth ini (`visitorPage`,
 *   `kaprodiPage`, `kalabPage`, `staflabPage`, `dosenPage`, `adminPage`), karena klik
 *   logout akan menghanguskan session Laravel di sisi server untuk test berikutnya.
 * - Untuk skenario yang secara khusus menguji alur Logout atau Ganti Password, gunakan
 *   browser context/page baru secara terisolasi via `loginAs(page, roleKey)`.
 */
function createRolePageFixture(roleKey) {
  return async ({ browser }, use) => {
    const context = await browser.newContext({
      storageState: authStatePath(roleKey),
    });
    const page = await context.newPage();
    try {
      await use(page);
    } finally {
      await context.close();
    }
  };
}

const test = base.test.extend({
  guestPage: async ({ browser }, use) => {
    const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
    const page = await context.newPage();
    try {
      await use(page);
    } finally {
      await context.close();
    }
  },
  visitorPage: createRolePageFixture('visitor'),
  kaprodiPage: createRolePageFixture('kaprodi'),
  kalabPage: createRolePageFixture('kalab'),
  staflabPage: createRolePageFixture('staflab'),
  dosenPage: createRolePageFixture('dosen'),
  adminPage: createRolePageFixture('admin'),
});

module.exports = {
  test,
  expect: base.expect,
};
