---
trigger: always_on
---

# Reuse, Anti-Duplikasi & Pembersihan Codebase

Aturan wajib untuk seluruh perubahan kode aplikasi maupun automated testing di repositori ini:

## 1. Audit Sebelum Membuat Baru (Anti-Double)
- **Selalu audit** file, model, controller, helper, Blade partial, migrasi, fixture, dan helper test yang sudah ada sebelum membuat file, fungsi, atau kelas baru.
- Cek khusus sebelum menulis kode test:
  - PHPUnit: periksa `tests/TestCase.php`, trait/helper bersama di `tests/`, enum (`App\Enums\*`), dan seeder (`database/seeders/`).
  - Playwright E2E: periksa `e2e/tests/helpers.js`, fixture di `e2e/fixtures/`, dan `e2e/playwright.config.js` (serta isolasi `e2e/demo/` agar tidak tercampur dengan suite fungsional).

## 2. Prioritaskan Reuse & Extend
- Utamakan **memakai ulang (reuse)** atau **memperluas (extend)** helper, scope Eloquent, partial Blade, dan fixture yang sudah ada daripada menyalin ulang logika yang sama di banyak file.
- Jangan meng-copy-paste alur autentikasi/login, pembuatan data booking/jadwal, atau validasi berulang di tiap file test; pusatkan pada helper/fixture modular yang terdokumentasi jelas.
- Hindari membuat konfigurasi paralel baru jika konfigurasi yang ada cukup diperluas (kecuali untuk kebutuhan yang memang harus terisolasi, seperti rekaman demo UAT).

## 3. Bersihkan Dead Code & Test Usang Saat Refactor
- Setiap kali melakukan refactor, perubahan route, penghapusan fitur, atau penggabungan helper:
  - **Laporkan** simbol, file, route, import, fixture, atau test lama yang menjadi yatim/usang.
  - **Bersihkan** dead code, import tak terpakai, dan test duplikat/usang secara tuntas agar tidak tersisa beban pemeliharaan.
  - **Verifikasi** setelah pembersihan dengan menjalankan syntax check (`php -l`), route/view check, dan seluruh test suite terkait.
