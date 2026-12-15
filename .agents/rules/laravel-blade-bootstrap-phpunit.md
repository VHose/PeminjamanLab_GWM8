---
trigger: model_decision
description: "Conventions and testing standards for this Laravel 12 + PHP 8.2 + Blade + Bootstrap 5 + jQuery/DataTables + PHPUnit 11 + Playwright JS project (no Vite/Tailwind/Livewire)."
---

# Laravel 12, Blade/Bootstrap 5 & Testing Standards (lab-booking)

## 1. Tech Stack Aktual
- **Backend**: PHP ^8.2, Laravel ^12.0, Eloquent ORM, Maatwebsite Excel ^3.1 (`maatwebsite/excel`), PSR-4 (`App\`, `Database\`, `Tests\`), Laravel Pint.
- **Database**: MySQL (development/production) & SQLite `:memory:` (PHPUnit). Pastikan seluruh perbandingan waktu (`H:i:s` vs `H:i`), tanggal, dan query kompatibel di kedua driver (gunakan `ScheduleSession::padSeconds()` dan helper model yang ada).
- **Frontend**: Server-rendered Blade templates, Bootstrap 5.3 (CDN), jQuery + DataTables 5 lokal (`public/assets/`). **Jangan** memperkenalkan Vite, Tailwind CSS, Livewire, Alpine.js, atau build pipeline JS tambahan.
- **Automated Testing**:
  - Backend Unit & Feature Tests: **PHPUnit 11** (`php artisan test`, `phpunit.xml` dengan SQLite `:memory:`, `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`).
  - Frontend E2E Tests: **Playwright Test** (`@playwright/test` ^1.51, JavaScript `.js` di folder `e2e/`).

## 2. Konvensi Backend & Model
- Gunakan `App\Enums\BookingStatus`, `App\Enums\BookingDetailStatus`, dan `App\Enums\WeekType` — hindari angka status mentah (`0/1/2/3/4`) di kode baru.
- Gunakan transaksi database (`DB::transaction`) dan row locking (`lockForUpdate` / `BookingDetail::lockRoomDate`) untuk operasi penjadwalan & persetujuan yang rawan race condition.
- Gunakan Form Request atau validasi terstruktur dengan pesan Bahasa Indonesia yang konsisten dengan tampilan UI.
- Lindungi setiap endpoint dengan middleware autentikasi & peran (`auth`, `role:...`, `visitor.approved`) serta otorisasi kepemilikan di controller.

## 3. Standar PHPUnit (Unit & Feature)
- Gunakan `RefreshDatabase` dan `Notification::fake()` / `Mail::fake()` untuk isolasi penuh tanpa mengirim email sungguhan.
- Hindari tanggal yang bergantung pada hari Minggu (ingat laboratorium tutup hari Minggu dan visitor punya aturan H-2); selalu pakai helper tanggal kerja deterministik (misal `Carbon::setTestNow(...)` atau helper skip-Sunday).
- Pisahkan unit test murni (logika kalender, deteksi bentrok, validasi domain) dari feature/integration test HTTP & RBAC.

## 4. Standar Playwright E2E (`e2e/`)
- Gunakan JavaScript (`.js`) sesuai konfigurasi `e2e/package.json`.
- Prioritaskan selector semantik & stabil (`getByRole`, `getByLabel`, `getByText`, `data-testid`, atau ID elemen eksplisit yang stabil) — hindari XPath acak atau rantai class CSS panjang.
- **Dilarang memakai `waitForTimeout` statis di test fungsional** (`e2e/tests/`): gunakan web-first assertions (`await expect(...).toBeVisible()`, `toBeEnabled()`, `toHaveURL()`) dan event/network waits (`waitForResponse`).
- Pisahkan state autentikasi via `storageState` per role & pastikan setiap test E2E yang mengubah data melakukan cleanup atau memakai slot/identitas terisolasi agar deterministik saat dijalankan berulang kali.
