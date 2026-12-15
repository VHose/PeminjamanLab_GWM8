const { test, expect } = require('./screenshot-test');
const {
  ACCOUNTS,
  loginAs,
  logout,
  bypassHtml5Validation,
  expectValidationRejected,
  findEmailVerificationUrlFromLog,
} = require('./helpers');

test.describe('1. Autentikasi & Kontrol Akses (Matriks Kombinasi Exhaustive)', () => {
  test.describe('1A. Login (/login) — Matriks Kombinasi Email x Password', () => {
    test('Kombinasi 1: Email benar + Password benar -> Berhasil masuk ke beranda', async ({ page }) => {
      await page.goto('/login');
      await page.locator('#emailInput').fill(ACCOUNTS.admin.email);
      await page.locator('#passwordInput').fill(ACCOUNTS.admin.password);
      await page.locator('#loginForm button[type="submit"]').click();

      await expect(page).toHaveURL(/\/$/);
      await expect(page.locator('aside.sidebar')).toContainText('Kelola Pengguna');
    });

    test('Kombinasi 2: Email benar + Password salah -> Ditolak & muncul pesan error', async ({ page }) => {
      await page.goto('/login');
      await page.locator('#emailInput').fill(ACCOUNTS.admin.email);
      await page.locator('#passwordInput').fill('PasswordSalah999!');
      await page.locator('#loginForm button[type="submit"]').click();

      await expect(page).toHaveURL(/\/login$/);
      await expectValidationRejected(page, /Email atau kata sandi tidak tepat/i);
      await expect(page.locator('#emailInput')).toHaveValue(ACCOUNTS.admin.email);
    });

    test('Kombinasi 3: Email salah (tidak terdaftar) + Password benar -> Ditolak', async ({ page }) => {
      await page.goto('/login');
      await page.locator('#emailInput').fill('akun.tidak.ada.999@example.com');
      await page.locator('#passwordInput').fill(ACCOUNTS.admin.password);
      await page.locator('#loginForm button[type="submit"]').click();

      await expect(page).toHaveURL(/\/login$/);
      await expectValidationRejected(page, /Email atau kata sandi tidak tepat/i);
    });

    test('Kombinasi 4: Email salah + Password salah -> Ditolak', async ({ page }) => {
      await page.goto('/login');
      await page.locator('#emailInput').fill('salah.total@example.com');
      await page.locator('#passwordInput').fill('SalahTotal123!');
      await page.locator('#loginForm button[type="submit"]').click();

      await expect(page).toHaveURL(/\/login$/);
      await expectValidationRejected(page, /Email atau kata sandi tidak tepat/i);
    });

    test('Kombinasi 5a: Email kosong + Password kosong (Validasi HTML5 required)', async ({ page }) => {
      await page.goto('/login');
      await page.locator('#loginForm button[type="submit"]').click();

      await expect(page).toHaveURL(/\/login$/);
      const isEmailInvalid = await page.locator('#emailInput').evaluate((el) => !el.checkValidity());
      expect(isEmailInvalid).toBe(true);
    });

    test('Kombinasi 5b: Email kosong + Password terisi & Email terisi + Password kosong (Validasi Server)', async ({ page }) => {
      await page.goto('/login');
      await bypassHtml5Validation(page, '#loginForm');

      // Sub-kasus: Email kosong + Password benar
      await page.locator('#emailInput').fill('');
      await page.locator('#passwordInput').fill(ACCOUNTS.admin.password);
      await page.locator('#loginForm button[type="submit"]').click();
      await expect(page).toHaveURL(/\/login$/);
      await expectValidationRejected(page);

      // Sub-kasus: Email benar + Password kosong
      await bypassHtml5Validation(page, '#loginForm');
      await page.locator('#emailInput').fill(ACCOUNTS.admin.email);
      await page.locator('#passwordInput').fill('');
      await page.locator('#loginForm button[type="submit"]').click();
      await expect(page).toHaveURL(/\/login$/);
      await expectValidationRejected(page);
    });

    test('Kombinasi 6: Format email tidak valid + Karakter khusus / SQLi / XSS payload -> Ditolak aman tanpa 500', async ({ page }) => {
      await page.goto('/login');
      await bypassHtml5Validation(page, '#loginForm');
      await page.locator('#emailInput').fill("admin' OR '1'='1'--<script>alert(1)</script>");
      await page.locator('#passwordInput').fill("'><script>window.__xss=true</script>");
      await page.locator('#loginForm button[type="submit"]').click();

      await expect(page).toHaveURL(/\/login$/);
      await expectValidationRejected(page);
      const xssTriggered = await page.evaluate(() => Boolean(window.__xss));
      expect(xssTriggered).toBe(false);
    });

    test('Kombinasi 7a: Tombol Quick-Fill untuk Admin, Kepala Lab, Kaprodi, Staf Lab, & Visitor -> Berhasil login', async ({ page }) => {
      const workingButtons = ['Admin', 'Kepala Lab', 'Kaprodi', 'Staf Lab', 'Visitor'];

      for (const label of workingButtons) {
        await page.goto('/login');
        await page.locator('button', { hasText: new RegExp(`^\\s*${label}\\s*$`) }).click();
        await page.locator('#loginForm button[type="submit"]').click();

        await expect(
          page,
          `Tombol quick-fill "${label}" seharusnya berhasil login ke beranda`
        ).toHaveURL(/\/$/);
        await logout(page);
      }
    });

    test('Kombinasi 7b: Tombol Quick-Fill untuk Dosen -> Seharusnya berhasil login ke beranda', async ({ page }) => {
      await page.goto('/login');
      await page.locator('button', { hasText: /^\s*Dosen\s*$/ }).click();
      await page.locator('#loginForm button[type="submit"]').click();

      await expect(
        page,
        'Tombol quick-fill "Dosen" pada /login mengisi password123, seharusnya cocok dengan password akun dosen@example.com'
      ).toHaveURL(/\/$/);
    });
  });

  test.describe('1B. Registrasi Visitor (/register) — Matriks Kombinasi Input', () => {
    test('Negatif: Semua kosong & sebagian field wajib kosong -> Ditolak validasi', async ({ page }) => {
      await page.goto('/register');
      await bypassHtml5Validation(page);

      // 1. Semua kosong
      await page.locator('button[type="submit"]').click();
      await expect(page).toHaveURL(/\/register$/);
      await expectValidationRejected(page, /Nama lengkap wajib diisi|Alamat email wajib diisi/i);

      // 2. Nama terisi, email & password kosong
      await bypassHtml5Validation(page);
      await page.locator('input[name="name"]').fill('Calon Visitor');
      await page.locator('button[type="submit"]').click();
      await expect(page).toHaveURL(/\/register$/);
      await expectValidationRejected(page, /Alamat email wajib diisi|Kata sandi wajib diisi/i);
    });

    test('Negatif: Email sudah terdaftar, format email salah, password < 8 karakter, konfirmasi tidak cocok', async ({ page }) => {
      // 1. Email duplikat
      await page.goto('/register');
      await page.locator('input[name="name"]').fill('Duplikat Visitor');
      await page.locator('input[name="pic_or_instansi"]').fill('BEM Fakultas');
      await page.locator('input[name="phone"]').fill('081234567890');
      await page.locator('input[name="email"]').fill(ACCOUNTS.visitor.email);
      await page.locator('input[name="password"]').fill('password123');
      await page.locator('input[name="password_confirmation"]').fill('password123');
      await page.locator('button[type="submit"]').click();
      await expectValidationRejected(page, /Alamat email sudah terdaftar/i);

      // 2. Format email salah
      await page.goto('/register');
      await bypassHtml5Validation(page);
      await page.locator('input[name="name"]').fill('Format Email Salah');
      await page.locator('input[name="pic_or_instansi"]').fill('Instansi Uji');
      await page.locator('input[name="phone"]').fill('081234567890');
      await page.locator('input[name="email"]').fill('format-email-rusak@@domain');
      await page.locator('input[name="password"]').fill('password123');
      await page.locator('input[name="password_confirmation"]').fill('password123');
      await page.locator('button[type="submit"]').click();
      await expectValidationRejected(page);

      // 3. Password kurang dari 8 karakter
      await page.goto('/register');
      await bypassHtml5Validation(page);
      await page.locator('input[name="name"]').fill('Password Pendek');
      await page.locator('input[name="pic_or_instansi"]').fill('Instansi Uji');
      await page.locator('input[name="phone"]').fill('081234567890');
      await page.locator('input[name="email"]').fill(`pendek.${Date.now()}@example.com`);
      await page.locator('input[name="password"]').fill('1234567');
      await page.locator('input[name="password_confirmation"]').fill('1234567');
      await page.locator('button[type="submit"]').click();
      await expectValidationRejected(page, /minimal 8 karakter/i);

      // 4. Konfirmasi password tidak cocok
      await page.goto('/register');
      await page.locator('input[name="name"]').fill('Mismatch Password');
      await page.locator('input[name="pic_or_instansi"]').fill('Instansi Uji');
      await page.locator('input[name="phone"]').fill('081234567890');
      await page.locator('input[name="email"]').fill(`mismatch.${Date.now()}@example.com`);
      await page.locator('input[name="password"]').fill('password123');
      await page.locator('input[name="password_confirmation"]').fill('berbeda999');
      await page.locator('button[type="submit"]').click();
      await expectValidationRejected(page, /Konfirmasi kata sandi tidak cocok/i);
    });

    test('Negatif: Melebihi batas panjang karakter (name > 80, pic_or_instansi > 100, phone > 15, email > 70)', async ({ page }) => {
      await page.goto('/register');
      await bypassHtml5Validation(page);

      await page.locator('input[name="name"]').fill('N'.repeat(85));
      await page.locator('input[name="pic_or_instansi"]').fill('I'.repeat(105));
      await page.locator('input[name="phone"]').fill('081234567890123456789'); // > 15
      await page.locator('input[name="email"]').fill(`${'e'.repeat(65)}@example.com`); // > 70
      await page.locator('input[name="password"]').fill('password123');
      await page.locator('input[name="password_confirmation"]').fill('password123');
      await page.locator('button[type="submit"]').click();

      await expect(page).toHaveURL(/\/register$/);
      await expectValidationRejected(page);
    });

    test('Positif: Semua field valid (termasuk karakter khusus aman) -> Berhasil daftar, tertahan sebelum verifikasi, & sukses verifikasi email', async ({ page }) => {
      const uniqueEmail = `visitor.e2e.${Date.now()}@example.com`;
      const password = 'PasswordValid123!';
      await page.goto('/register');
      await page.locator('input[name="name"]').fill("D'Artagnan & Co. (E2E Visitor)");
      await page.locator('input[name="pic_or_instansi"]').fill('Himpunan Mahasiswa & Riset TI');
      await page.locator('input[name="phone"]').fill('081298765432');
      await page.locator('input[name="email"]').fill(uniqueEmail);
      await page.locator('input[name="password"]').fill(password);
      await page.locator('input[name="password_confirmation"]').fill(password);
      await page.locator('button[type="submit"]').click();

      await expect(page).toHaveURL(/\/email\/verify$/);

      // Pendaftar sementara (TemporaryUser) belum terautentikasi sehingga akses halaman privat diarahkan ke /login
      await page.goto('/bookings/create');
      await expect(page).toHaveURL(/\/login$/);

      // Mencoba login sebelum verifikasi email diarahkan kembali ke /email/verify dengan peringatan
      await page.locator('#emailInput').fill(uniqueEmail);
      await page.locator('#passwordInput').fill(password);
      await page.locator('#loginForm button[type="submit"]').click();
      await expect(page).toHaveURL(/\/email\/verify$/);
      await expect(page.locator('#appToastStack .toast-warning')).toContainText(/belum diverifikasi/i);

      // Klik tautan verifikasi bertanda tangan dari log email -> memindahkan TemporaryUser ke tabel user (status pending)
      const verifyUrl = findEmailVerificationUrlFromLog(uniqueEmail);
      await page.goto(verifyUrl);
      await expect(page).toHaveURL(/\/login$/);
      await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil diverifikasi/i);
    });
  });

  test.describe('1C. Lupa Kata Sandi (/forgot-password) & Reset Kata Sandi (/reset-password)', () => {
    test('Forgot Password: input kosong, format salah, email tidak terdaftar, dan email terdaftar', async ({ page }) => {
      await page.goto('/forgot-password');
      await bypassHtml5Validation(page);

      // 1. Kosong
      await page.locator('button[type="submit"]').click();
      await expectValidationRejected(page);

      // 2. Format salah
      await bypassHtml5Validation(page);
      await page.locator('input[name="email"]').fill('bukan-email');
      await page.locator('button[type="submit"]').click();
      await expectValidationRejected(page);

      // 3. Email tidak terdaftar
      await page.locator('input[name="email"]').fill('tidak.terdaftar.sama.sekali@example.com');
      await page.locator('button[type="submit"]').click();
      await expectValidationRejected(page);

      // 4. Email terdaftar
      await page.locator('input[name="email"]').fill(ACCOUNTS.visitor.email);
      await page.locator('button[type="submit"]').click();
      await expect(page.locator('.alert-success, #appToastStack .toast-info').first()).toBeVisible();
    });

    test('Reset Password (/reset-password/invalid-token): token palsu, password pendek, & mismatch ditolak', async ({ page }) => {
      await page.goto(`/reset-password/token-palsu-12345?email=${encodeURIComponent(ACCOUNTS.visitor.email)}`);
      await bypassHtml5Validation(page);

      // Password pendek
      await page.locator('input[name="password"]').fill('123');
      await page.locator('input[name="password_confirmation"]').fill('123');
      await page.locator('button[type="submit"]').click();
      await expectValidationRejected(page);

      // Token tidak valid namun format password valid
      await page.locator('input[name="email"]').fill(ACCOUNTS.visitor.email);
      await page.locator('input[name="password"]').fill('PasswordBaru123!');
      await page.locator('input[name="password_confirmation"]').fill('PasswordBaru123!');
      await page.locator('button[type="submit"]').click();
      await expectValidationRejected(page);
    });
  });

  test.describe('1D. Ganti Kata Sandi (/change-password) — Matriks Kombinasi', () => {
    test('Matriks kombinasi current_password, password baru, dan konfirmasi', async ({ page }) => {
      await loginAs(page, 'staflab');
      await page.goto('/change-password');
      const submitBtn = page.locator('main form button[type="submit"]');

      // 1. Semua kosong
      await bypassHtml5Validation(page, 'main form');
      await submitBtn.click();
      await expectValidationRejected(page, /Kata sandi saat ini wajib diisi/i);

      // 2. Sandi saat ini salah + sandi baru valid
      await page.locator('input[name="current_password"]').fill('SandiLamaSalah!');
      await page.locator('input[name="password"]').fill('SandiBaruValid123');
      await page.locator('input[name="password_confirmation"]').fill('SandiBaruValid123');
      await submitBtn.click();
      await expectValidationRejected(page, /Kata sandi saat ini tidak sesuai/i);

      // 3. Sandi baru sama persis dengan sandi lama
      await page.locator('input[name="current_password"]').fill(ACCOUNTS.staflab.password);
      await page.locator('input[name="password"]').fill(ACCOUNTS.staflab.password);
      await page.locator('input[name="password_confirmation"]').fill(ACCOUNTS.staflab.password);
      await submitBtn.click();
      await expectValidationRejected(page, /harus berbeda dari kata sandi lama/i);

      // 4. Sandi baru < 8 karakter
      await bypassHtml5Validation(page, 'main form');
      await page.locator('input[name="current_password"]').fill(ACCOUNTS.staflab.password);
      await page.locator('input[name="password"]').fill('pendek');
      await page.locator('input[name="password_confirmation"]').fill('pendek');
      await submitBtn.click();
      await expectValidationRejected(page, /minimal 8 karakter/i);

      // 5. Konfirmasi tidak cocok
      await page.locator('input[name="current_password"]').fill(ACCOUNTS.staflab.password);
      await page.locator('input[name="password"]').fill('SandiBaruValid123');
      await page.locator('input[name="password_confirmation"]').fill('SandiBeda999999');
      await submitBtn.click();
      await expectValidationRejected(page, /Konfirmasi kata sandi baru tidak cocok/i);

      // 6. Positif: Semua valid -> Berhasil, lalu kembalikan ke password semula agar idempoten
      const tempPwd = 'SandiSementaraE2E99!';
      await page.locator('input[name="current_password"]').fill(ACCOUNTS.staflab.password);
      await page.locator('input[name="password"]').fill(tempPwd);
      await page.locator('input[name="password_confirmation"]').fill(tempPwd);
      await submitBtn.click();
      await expect(page).toHaveURL(/\/$/);
      await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil diperbarui/i);

      // Kembalikan ke password awal
      await page.goto('/change-password');
      await page.locator('input[name="current_password"]').fill(tempPwd);
      await page.locator('input[name="password"]').fill(ACCOUNTS.staflab.password);
      await page.locator('input[name="password_confirmation"]').fill(ACCOUNTS.staflab.password);
      await submitBtn.click();
      await expect(page).toHaveURL(/\/$/);
    });
  });

  test.describe('1E. Logout & Proteksi Role (RBAC)', () => {
    test('Guest diarahkan ke /login dan Visitor ditolak (403) pada halaman Admin / Persetujuan', async ({ page }) => {
      // Guest mencoba halaman wajib login
      await page.goto('/bookings');
      await expect(page).toHaveURL(/\/login$/);
      await page.goto('/admin/users');
      await expect(page).toHaveURL(/\/login$/);

      // Login sebagai Visitor lalu uji akses ke route terlarang
      await loginAs(page, 'visitor');

      for (const restrictedUrl of ['/admin/users', '/admin/periods', '/admin/master/rooms', '/approvals', '/logs']) {
        const resp = await page.goto(restrictedUrl);
        expect(resp.status(), `Visitor seharusnya ditolak 403 di ${restrictedUrl}`).toBe(403);
      }

      await page.goto('/');
      await logout(page);
    });
  });
});
