const fs = require('fs');
const {
  IS_EXTERNAL_BASE_URL,
  E2E_DB_PATH,
  E2E_UPLOAD_DIR,
  E2E_AUTH_DIR,
} = require('./e2e-env');

function safeRemove(targetPath) {
  try {
    fs.rmSync(targetPath, { recursive: true, force: true });
  } catch (_) {
    // Antisipasi file masih terkunci sesaat oleh proses PHP di Windows (EBUSY);
    // run berikutnya akan tetap menimpa bersih di start-e2e-server.js sebelum server naik.
  }
}

module.exports = async function globalTeardown() {
  safeRemove(E2E_AUTH_DIR);

  if (!IS_EXTERNAL_BASE_URL) {
    safeRemove(E2E_UPLOAD_DIR);
    safeRemove(E2E_DB_PATH);
    safeRemove(`${E2E_DB_PATH}-wal`);
    safeRemove(`${E2E_DB_PATH}-shm`);
  }
};
