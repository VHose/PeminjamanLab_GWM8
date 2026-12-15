const path = require('path');

const E2E_ROOT = __dirname;
const REPO_ROOT = path.resolve(E2E_ROOT, '..');
const E2E_PORT = Number(process.env.E2E_PORT || 8009);
const IS_EXTERNAL_BASE_URL = Boolean(process.env.BASE_URL);
const E2E_BASE_URL = process.env.BASE_URL || `http://127.0.0.1:${E2E_PORT}`;

const E2E_DB_PATH = path.join(REPO_ROOT, 'database', 'e2e-testing.sqlite');
const E2E_UPLOAD_DIR = path.join(REPO_ROOT, 'storage', 'framework', 'testing', 'e2e-uploads');
const E2E_AUTH_DIR = path.join(E2E_ROOT, '.auth');

const ROLE_KEYS = ['visitor', 'kaprodi', 'kalab', 'staflab', 'dosen', 'admin'];

function authStatePath(roleKey) {
  return path.join(E2E_AUTH_DIR, `${roleKey}.json`);
}

function buildIsolatedLaravelEnv() {
  return {
    ...process.env,
    APP_ENV: 'testing',
    APP_URL: E2E_BASE_URL,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: E2E_DB_PATH,
    FILESYSTEM_LOCAL_ROOT: E2E_UPLOAD_DIR,
    MAIL_MAILER: 'log',
    QUEUE_CONNECTION: 'sync',
    SESSION_DRIVER: 'file',
    CACHE_STORE: 'file',
  };
}

module.exports = {
  E2E_ROOT,
  REPO_ROOT,
  E2E_PORT,
  IS_EXTERNAL_BASE_URL,
  E2E_BASE_URL,
  E2E_DB_PATH,
  E2E_UPLOAD_DIR,
  E2E_AUTH_DIR,
  ROLE_KEYS,
  authStatePath,
  buildIsolatedLaravelEnv,
};
