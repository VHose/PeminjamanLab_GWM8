const fs = require('fs');
const { test: setup } = require('@playwright/test');
const { E2E_AUTH_DIR, ROLE_KEYS, authStatePath } = require('../e2e-env');
const { loginAs } = require('./helpers');

setup.describe.configure({ mode: 'serial' });

for (const roleKey of ROLE_KEYS) {
  setup(`autentikasi storageState untuk peran: ${roleKey}`, async ({ browser }) => {
    fs.mkdirSync(E2E_AUTH_DIR, { recursive: true });

    const context = await browser.newContext();
    const page = await context.newPage();

    try {
      await loginAs(page, roleKey);
      await context.storageState({ path: authStatePath(roleKey) });
    } finally {
      await context.close();
    }
  });
}
