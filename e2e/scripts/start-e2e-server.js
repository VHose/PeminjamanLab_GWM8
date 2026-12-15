const fs = require('fs');
const { execFileSync, spawn } = require('child_process');
const {
  REPO_ROOT,
  E2E_PORT,
  E2E_DB_PATH,
  E2E_UPLOAD_DIR,
  E2E_AUTH_DIR,
  buildIsolatedLaravelEnv,
} = require('../e2e-env');

function safeRemove(targetPath) {
  try {
    fs.rmSync(targetPath, { recursive: true, force: true });
  } catch (_) {}
}

function prepareIsolatedStorageAndDatabase(env) {
  // Bersihkan database SQLite (beserta WAL/SHM), folder upload E2E, dan auth cache sebelum server naik
  safeRemove(E2E_DB_PATH);
  safeRemove(`${E2E_DB_PATH}-wal`);
  safeRemove(`${E2E_DB_PATH}-shm`);
  safeRemove(E2E_UPLOAD_DIR);
  safeRemove(E2E_AUTH_DIR);

  fs.mkdirSync(E2E_UPLOAD_DIR, { recursive: true });
  fs.mkdirSync(E2E_AUTH_DIR, { recursive: true });
  fs.writeFileSync(E2E_DB_PATH, '');

  const runArtisan = (args) => {
    execFileSync('php', ['artisan', ...args], {
      cwd: REPO_ROOT,
      env,
      stdio: 'inherit',
    });
  };

  console.log(`[E2E] Menyiapkan SQLite terisolasi: ${E2E_DB_PATH}`);
  runArtisan(['migrate:fresh', '--seed', '--force']);
  runArtisan(['db:seed', '--class=ScheduleSeeder', '--force']);

  // Aktifkan WAL mode dan busy_timeout agar single-worker Windows bebas SQLITE_BUSY
  execFileSync(
    'php',
    [
      '-r',
      '$pdo = new PDO("sqlite:" . $argv[1]); $pdo->exec("PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;");',
      E2E_DB_PATH,
    ],
    { cwd: REPO_ROOT, env, stdio: 'inherit' }
  );
}

const env = buildIsolatedLaravelEnv();
prepareIsolatedStorageAndDatabase(env);

console.log(`[E2E] Menjalankan server Laravel terisolasi di http://127.0.0.1:${E2E_PORT}`);
const server = spawn(
  'php',
  ['artisan', 'serve', '--host=127.0.0.1', `--port=${E2E_PORT}`],
  {
    cwd: REPO_ROOT,
    env,
    stdio: 'inherit',
  }
);

function shutdown() {
  if (!server.killed) {
    server.kill('SIGTERM');
  }
}

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
server.on('exit', (code) => process.exit(code ?? 0));
