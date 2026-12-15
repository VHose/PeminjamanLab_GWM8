const { test, expect } = require('./screenshot-test');
const {
  ACCOUNTS,
  fixturePath,
  resolveScheduleXlsx,
  resolveScheduleCsv,
  resolveStaffCsv,
  loginAs,
  confirmAppDialog,
  bypassHtml5Validation,
  expectValidationRejected,
  findEmailVerificationUrlFromLog,
} = require('./helpers');

test.describe('4. Persetujuan Visitor, Kelola Pengguna & Peran, Upload Staf, & Import Jadwal', () => {
  test('4A. Persetujuan Akun Visitor (/admin/visitor-approvals) — Search, Filter, Setujui, & Tolak', async ({ page }) => {
    const pendingEmail = `pending.vis.${Date.now()}@example.com`;
    const pendingName = `Visitor Uji Approval ${Date.now().toString().slice(-4)}`;

    await page.goto('/register');
    await page.locator('input[name="name"]').fill(pendingName);
    await page.locator('input[name="pic_or_instansi"]').fill('Komunitas Riset E2E');
    await page.locator('input[name="phone"]').fill('081311223344');
    await page.locator('input[name="email"]').fill(pendingEmail);
    await page.locator('input[name="password"]').fill('Password123!');
    await page.locator('input[name="password_confirmation"]').fill('Password123!');
    await page.locator('main form button[type="submit"]').click();
    await expect(page).toHaveURL(/\/email\/verify$/);

    // Selesaikan verifikasi email agar akun berpindah dari temporary_user ke daftar Persetujuan Visitor
    const verifyUrl = findEmailVerificationUrlFromLog(pendingEmail);
    await page.goto(verifyUrl);
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil diverifikasi/i);

    await loginAs(page, 'admin');
    await page.goto('/admin/visitor-approvals');

    // 1. Search DataTables: tidak ada, sebagian huruf, dan nama persis
    const dtSearch = page.locator('#visitorApprovalsTable_filter input[type="search"]');
    await dtSearch.fill('NAMA_YANG_MUSTAHIL_ADA_999');
    await expect(page.locator('#visitorApprovalsTable tbody')).toContainText(/Tidak ada data pendaftar yang cocok/i);

    await dtSearch.fill(pendingName.slice(-6));
    await expect(page.locator('#visitorApprovalsTable tbody')).toContainText(pendingName);

    await dtSearch.fill(pendingName);
    await expect(page.locator('#visitorApprovalsTable tbody tr', { hasText: pendingName })).toBeVisible();

    // 2. Uji Filter query ?status=pending & tombol "Tampilkan Semua"
    await page.goto('/admin/visitor-approvals?status=pending');
    await expect(page.locator('a', { hasText: 'Tampilkan Semua' })).toBeVisible();
    await page.locator('a', { hasText: 'Tampilkan Semua' }).click();
    await expect(page).toHaveURL(/\/admin\/(users\?tab=visitors|visitor-approvals)$/);

    // 3. Tolak akun dengan alasan > 255 karakter (Negatif)
    await page.locator('#visitorApprovalsTable_filter input[type="search"]').fill(pendingName);
    const rowForReject = page.locator('#visitorApprovalsTable tbody tr', { hasText: pendingName });
    const rejectBtn = rowForReject.locator('button[title="Tolak Akun"]');
    const modalSelector = await rejectBtn.getAttribute('data-bs-target');
    await rejectBtn.click();
    const rejectModal = page.locator(modalSelector);
    await expect(rejectModal).toBeVisible();
    await rejectModal.locator('textarea[name="reason"]').fill('A'.repeat(265));
    await rejectModal.locator('button[type="submit"]').click();
    await expectValidationRejected(page, /255|reason/i);

    // 4. Tolak akun dengan alasan valid -> status berubah menjadi Ditolak
    await page.locator('#visitorApprovalsTable_filter input[type="search"]').fill(pendingName);
    await page.locator('#visitorApprovalsTable tbody tr', { hasText: pendingName }).locator('button[title="Tolak Akun"]').click();
    await expect(rejectModal).toBeVisible();
    await rejectModal.locator('textarea[name="reason"]').fill('Data instansi belum lengkap.');
    await rejectModal.locator('button[type="submit"]').click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil ditolak/i);

    // 5. Setujui kembali akun tersebut -> status berubah menjadi Aktif
    await page.locator('#visitorApprovalsTable_filter input[type="search"]').fill(pendingName);
    await page.locator('#visitorApprovalsTable tbody tr', { hasText: pendingName }).locator('button[title="Setujui Akun"]').click();
    await confirmAppDialog(page);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil disetujui/i);
  });

  test('4B. Kelola Pengguna & Peran (/admin/users) — Matriks Tambah User, Reset Sandi, Peran & Masa Jabatan, Search & Filter', async ({ page }) => {
    await loginAs(page, 'admin');
    await page.goto('/admin/users');

    const openAddModal = async () => {
      await page.goto('/admin/users');
      await page.locator('button[data-bs-target="#addUserModal"]').click();
      await expect(page.locator('#addUserModal')).toBeVisible();
    };

    // 1a. Semua kosong
    await openAddModal();
    await bypassHtml5Validation(page, '#addUserModal form');
    await page.locator('#addUserModal button[type="submit"]').click();
    await expectValidationRejected(page, /NIK\/ID Admin wajib diisi|Email wajib diisi/i);

    // 1b. Email duplikat
    await openAddModal();
    await page.locator('#addUserModal input[name="id"]').fill('DUP999');
    await page.locator('#addUserModal input[name="name"]').fill('Duplikat Email');
    await page.locator('#addUserModal input[name="email"]').fill(ACCOUNTS.admin.email);
    await page.locator('#addUserModal input[name="password"]').fill('Password123!');
    await page.locator('#addUserModal input[name="password_confirmation"]').fill('Password123!');
    await page.locator('#addUserModal button[type="submit"]').click();
    await expectValidationRejected(page, /Email sudah terdaftar/i);

    // 1c. Melebihi batas panjang & mismatch password
    await openAddModal();
    await bypassHtml5Validation(page, '#addUserModal form');
    await page.locator('#addUserModal input[name="id"]').fill('IDTERLALUPANJANG99');
    await page.locator('#addUserModal input[name="name"]').fill('N'.repeat(85));
    await page.locator('#addUserModal input[name="email"]').fill(`len.${Date.now()}@example.com`);
    await page.locator('#addUserModal input[name="phone"]').fill('08123456789012345678');
    await page.locator('#addUserModal input[name="password"]').fill('Password123!');
    await page.locator('#addUserModal input[name="password_confirmation"]').fill('BedaSandi999!');
    await page.locator('#addUserModal button[type="submit"]').click();
    await expectValidationRejected(page);

    // 2. Positif Tambah Pengguna Dosen (auto-fill 2x NIK & karakter khusus nama)
    const suffix = Date.now().toString().slice(-4);
    const newNik = `72U${suffix}`;
    const newName = `Dr. O'Neil & Co. ${suffix}`;
    const newEmail = `dosen.u.${suffix}@maranatha.ac.id`;

    await openAddModal();
    await page.locator('#addUserModal input[name="id"]').fill(newNik);
    await page.locator('#addUserModal input[name="name"]').fill(newName);
    await page.locator('#addUserModal input[name="email"]').fill(newEmail);
    await page.locator('#addUserModal input[name="phone"]').fill('08123450001');
    await page.locator('#addUserModal select[name="study_program_id"]').selectOption('72');
    const dosenRoleVal = await page
      .locator('#addUserRoleSelect option[data-role-name="Dosen"]')
      .getAttribute('value');
    await page.locator('#addUserRoleSelect').selectOption(dosenRoleVal);
    await expect(page.locator('#addUserPassword')).toHaveValue(newNik + newNik);
    await page.locator('#addUserModal button[type="submit"]').click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil dibuat/i);

    // 3. Search & Kombinasi Filter + Reset
    const dtSearch = page.locator('#usersTable_filter input[type="search"]');
    await dtSearch.fill('USER_TIDAK_ADA_9999');
    await expect(page.locator('#usersTable tbody')).toContainText(/Tidak ada data yang cocok/i);

    await dtSearch.fill(suffix);
    await expect(page.locator('#usersTable tbody')).toContainText(newName);
    await expect(page.locator('#usersTable tbody')).toContainText(newEmail);
    await dtSearch.fill('');

    await page.locator('#userRoleFilter').selectOption(dosenRoleVal);
    await page.locator('#userProdiFilter').selectOption('72');
    await page.locator('#userStatusFilter').selectOption('1');
    await expect(page.locator('#btnResetUserFilter')).toBeVisible();

    await page.locator('#btnResetUserFilter').click();
    await expect(page.locator('#btnResetUserFilter')).toBeHidden();

    // 4. Reset Kata Sandi Pengguna
    await dtSearch.fill(newEmail);
    const userRow = page.locator('#usersTable tbody tr', { hasText: newEmail });
    const resetModalTarget = await userRow.locator('button', { hasText: 'Reset Sandi' }).getAttribute('data-bs-target');
    await userRow.locator('button', { hasText: 'Reset Sandi' }).click();
    const resetModal = page.locator(resetModalTarget);
    await expect(resetModal).toBeVisible();

    await resetModal.locator('input[name="password"]').fill('ResetValid123!');
    await resetModal.locator('input[name="password_confirmation"]').fill('TidakCocok999!');
    await resetModal.locator('button[type="submit"]').click();
    await expectValidationRejected(page, /Konfirmasi|confirmation|cocok/i);

    await page.locator('#usersTable_filter input[type="search"]').fill(newEmail);
    await page.locator('#usersTable tbody tr', { hasText: newEmail }).locator('button', { hasText: 'Reset Sandi' }).click();
    await expect(resetModal).toBeVisible();
    await resetModal.locator('input[name="password"]').fill('ResetValid123!');
    await resetModal.locator('input[name="password_confirmation"]').fill('ResetValid123!');
    await resetModal.locator('button[type="submit"]').click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil direset/i);

    // 5. Kelola Peran & Validasi Masa Jabatan (end_date < start_date ditolak, lalu simpan valid)
    await page.locator('#usersTable_filter input[type="search"]').fill(newEmail);
    const roleModalTarget = await page
      .locator('#usersTable tbody tr', { hasText: newEmail })
      .locator('button', { hasText: 'Kelola Peran' })
      .getAttribute('data-bs-target');
    await page.locator('#usersTable tbody tr', { hasText: newEmail }).locator('button', { hasText: 'Kelola Peran' }).click();
    const roleModal = page.locator(roleModalTarget);
    await expect(roleModal).toBeVisible();

    const tenureCard = roleModal.locator('.role-assignment-card[data-requires-tenure="1"]').first();
    await tenureCard.locator('.user-role-checkbox').check();
    await tenureCard.locator('.role-start-date').fill('2027-06-01');
    await tenureCard.locator('.role-end-date').fill('2027-05-01');
    await roleModal.locator('button[type="submit"]').click();
    await expectValidationRejected(page, /tidak boleh lebih awal dari tanggal mulai/i);

    await page.locator('#usersTable_filter input[type="search"]').fill(newEmail);
    await page.locator('#usersTable tbody tr', { hasText: newEmail }).locator('button', { hasText: 'Kelola Peran' }).click();
    await expect(roleModal).toBeVisible();
    await roleModal.locator('button[type="submit"]').click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Peran untuk/i);

    // 6. Toggle Aktif -> Nonaktif & verifikasi pada filter Status Nonaktif
    await page.locator('#usersTable_filter input[type="search"]').fill(newEmail);
    await page.locator('#usersTable tbody tr', { hasText: newEmail }).locator('form[action$="/toggle"] button[type="submit"]').click();
    await confirmAppDialog(page);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Status aktif pengguna/i);

    await page.locator('#userStatusFilter').selectOption('0');
    await page.locator('#usersTable_filter input[type="search"]').fill(newEmail);
    await expect(page.locator('#usersTable tbody')).toContainText(newName);
  });

  test('4C-1. Upload Daftar Staf Lab (/admin/user-roles/upload) — Matriks Negatif (.exe, >2MB, Kosong) & Positif (CSV & Teks)', async ({ page }) => {
    await loginAs(page, 'admin');

    const openUploadModal = async () => {
      await page.goto('/admin/users');
      await page.locator('button[data-bs-target="#uploadStaffModal"]').click();
      await expect(page.locator('#uploadStaffModal')).toBeVisible();
    };

    // 1. Negatif: Tanpa berkas & tanpa teks
    await openUploadModal();
    await page.locator('#uploadStaffModal button[type="submit"]').click();
    await expectValidationRejected(page, /Silakan unggah berkas CSV\/XLSX atau tempel teks daftar staf/i);

    // 2. Negatif: Ekstensi invalid (.exe)
    await openUploadModal();
    await page.locator('#uploadStaffModal input[name="staff_file"]').setInputFiles(fixturePath('invalid-script.exe'));
    await page.locator('#uploadStaffModal button[type="submit"]').click();
    await expectValidationRejected(page, /CSV, TXT, XLS, atau XLSX|mimes/i);

    // 3. Negatif: Ukuran melebihi 2 MB (oversized-3mb.csv)
    await openUploadModal();
    await page.locator('#uploadStaffModal input[name="staff_file"]').setInputFiles(fixturePath('oversized-3mb.csv'));
    await page.locator('#uploadStaffModal button[type="submit"]').click();
    await expectValidationRejected(page, /2048|kilobytes|ukurannya|staff_file/i);

    // 4. Positif: Upload via CSV valid & via tempel teks -> verifikasi data tersimpan di tabel pengguna
    await openUploadModal();
    await page.locator('#uploadStaffModal input[name="staff_file"]').setInputFiles(resolveStaffCsv());
    await page.locator('#uploadStaffModal button[type="submit"]').click();
    await expect(page).toHaveURL(/\/admin\/users/);
    await page.locator('#usersTable_filter input[type="search"]').fill('staf.e2e1@maranatha.ac.id');
    await expect(page.locator('#usersTable tbody')).toContainText('Staf E2E Satu');

    await openUploadModal();
    const sfx = Date.now().toString().slice(-3);
    const textStaffId = `STFT${sfx}`;
    const textStaffEmail = `stft${sfx}@maranatha.ac.id`;
    await page
      .locator('#uploadStaffModal textarea[name="staff_text"]')
      .fill(`${textStaffId}, Staf Teks E2E, ${textStaffEmail}, Staf_Lab, 72`);
    await page.locator('#uploadStaffModal button[type="submit"]').click();
    await expect(page).toHaveURL(/\/admin\/users/);
    await page.locator('#usersTable_filter input[type="search"]').fill(textStaffEmail);
    await expect(page.locator('#usersTable tbody')).toContainText('Staf Teks E2E');
  });

  test('4C-3. Tampilan Toast Sukses Setelah Redirect Upload Daftar Staf Lab (/admin/user-roles/upload)', async ({ page }) => {
    await loginAs(page, 'admin');
    await page.goto('/admin/users');
    await page.locator('button[data-bs-target="#uploadStaffModal"]').click();
    await expect(page.locator('#uploadStaffModal')).toBeVisible();
    await page.locator('#uploadStaffModal input[name="staff_file"]').setInputFiles(resolveStaffCsv());
    await page.locator('#uploadStaffModal button[type="submit"]').click();
    await expect(
      page.locator('#appToastStack .toast-success'),
      'Setelah upload daftar staf lab selesai, pesan flash sukses seharusnya tidak hilang akibat redirect berantai'
    ).toContainText(/Berhasil memproses/i);
  });

  test('4C-2. Upload Daftar Staf Lab Berformat .xlsx Sesuai Label UI ("CSV atau XLSX")', async ({ page }) => {
    await loginAs(page, 'admin');
    await page.goto('/admin/users');
    await page.locator('button[data-bs-target="#uploadStaffModal"]').click();
    await expect(page.locator('#uploadStaffModal')).toBeVisible();

    await page.locator('#uploadStaffModal input[name="staff_file"]').setInputFiles(fixturePath('staff-sample.xlsx'));
    await page.locator('#uploadStaffModal button[type="submit"]').click();
    await expect(
      page.locator('#appToastStack .toast-success'),
      'Modal UI menampilkan label "Upload Berkas File (CSV atau XLSX)", sehingga unggah .xlsx seharusnya diterima dan diproses'
    ).toContainText(/Berhasil memproses/i);
  });

  test('4D-1. Import Jadwal Kuliah Excel/CSV (/admin/schedules/import) — Matriks Negatif & Verifikasi Pemrosesan File Asli (.xlsx & .csv)', async ({ page }) => {
    test.setTimeout(180000);
    await loginAs(page, 'admin');
    await page.goto('/admin/schedules/import');

    // 1. Negatif: Klik Import tanpa memilih file -> muncul toast peringatan
    await bypassHtml5Validation(page, '#formImportSchedule');
    await page.locator('#btnSubmitImport').click();
    await expectValidationRejected(page, /pilih file Excel \/ CSV terlebih dahulu/i);

    // 2. Negatif: Ekstensi salah (.pdf)
    await page.goto('/admin/schedules/import');
    await page.locator('input[name="file"]').setInputFiles(fixturePath('valid-document.pdf'));
    await page.locator('#btnSubmitImport').click();
    await expectValidationRejected(page, /Gagal|Excel|CSV|mimes/i);

    // 3. Negatif: Ukuran file > 10 MB (oversized-11mb.csv)
    await page.goto('/admin/schedules/import');
    await page.locator('input[name="file"]').setInputFiles(fixturePath('oversized-11mb.csv'));
    await page.locator('#btnSubmitImport').click();
    await expectValidationRejected(page, /Gagal|10 MB|10240|kesalahan/i);

    // 4. Edge Case CSV ruang non-lab & baris tidak lengkap -> diproses aman hingga selesai ("Selesai!")
    await page.goto('/admin/schedules/import');
    await page.locator('input[name="file"]').setInputFiles(fixturePath('schedule-nonlab-only.csv'));
    await page.locator('#btnSubmitImport').click();
    await expect(page.locator('#progressStatusText')).toContainText('Selesai!', { timeout: 30000 });
    await expect(page.locator('#appToastStack .app-toast-card').first()).toBeVisible({ timeout: 15000 });

    // 5. Positif: Upload CSV jadwal valid & file Excel asli (Jadwal_Perkuliahan_Prodi_IF_dan_SI_Semester_Ganjil_2026_2027.xlsx)
    await page.goto('/admin/schedules/import');
    await page.locator('input[name="file"]').setInputFiles(resolveScheduleCsv());
    await page.locator('#btnSubmitImport').click();
    await expect(page.locator('#progressStatusText')).toContainText('Selesai!', { timeout: 45000 });
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Jadwal berhasil diimport/i, { timeout: 15000 });

    await page.goto('/admin/schedules/import');
    await page.locator('input[name="file"]').setInputFiles(resolveScheduleXlsx());
    await page.locator('#btnSubmitImport').click();
    await expect(page.locator('#progressStatusText')).toContainText('Selesai!', { timeout: 120000 });
    await page.captureStep('import-jadwal-excel-selesai-100-persen');
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Jadwal berhasil diimport/i, { timeout: 20000 });

    // Verifikasi catatan import tercatat pada halaman Log Audit (/logs)
    await page.goto('/logs');
    await expect(page.locator('#logsTable tbody')).toContainText(/Import jadwal kuliah untuk periode/i);
  });

  test('4D-2. Tampilan Toast Sukses Setelah Redirect Import Jadwal Kuliah (/admin/schedules/import)', async ({ page }) => {
    test.setTimeout(60000);
    await loginAs(page, 'admin');
    await page.goto('/admin/schedules/import');
    await page.locator('input[name="file"]').setInputFiles(resolveScheduleCsv());
    await page.locator('#btnSubmitImport').click();

    await expect(page.locator('#progressStatusText')).toContainText('Selesai!', { timeout: 30000 });
    await expect(
      page.locator('#appToastStack .toast-success'),
      'Setelah halaman dimuat ulang pasca-import jadwal, pesan flash sukses seharusnya tampil ke pengguna'
    ).toContainText(/Jadwal berhasil diimport/i, { timeout: 15000 });
  });
});
