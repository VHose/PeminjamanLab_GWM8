const { test, expect } = require('./screenshot-test');
const {
  loginAs,
  confirmAppDialog,
  bypassHtml5Validation,
  expectValidationRejected,
} = require('./helpers');

test.describe('5. Periode Akademik, Hari Libur, Master Data, Log Audit, & Route Jadwal Kelas', () => {
  test('5A. CRUD Periode Semester (/admin/periods) & Hari Libur (/holidays) — Matriks Kombinasi', async ({ page }) => {
    await loginAs(page, 'admin');
    const submitForm = () => page.locator('main form button[type="submit"]').first().click();

    // 1. Negatif Periode: Kosong semua
    await page.goto('/admin/periods/create');
    await bypassHtml5Validation(page, 'main form');
    await submitForm();
    await expectValidationRejected(page, /Nama periode wajib diisi/i);

    // 2. Negatif Periode: start_date BUKAN hari Senin (Selasa 2028-02-08)
    await page.goto('/admin/periods/create');
    await page.locator('input[name="name"]').fill('2028/2029 Genap');
    await page.locator('input[name="start_date"]').fill('2028-02-08');
    await page.locator('input[name="end_date"]').fill('2028-06-30');
    await submitForm();
    await expectValidationRejected(page, /wajib jatuh pada hari Senin/i);

    // 3. Negatif Periode: end_date <= start_date
    await page.goto('/admin/periods/create');
    await page.locator('input[name="name"]').fill('2028/2029 Genap');
    await page.locator('input[name="start_date"]').fill('2028-02-07');
    await page.locator('input[name="end_date"]').fill('2028-02-01');
    await submitForm();
    await expectValidationRejected(page, /setelah tanggal mulai/i);

    // 4. Negatif Periode: UAS sebelum UTS selesai
    await page.goto('/admin/periods/create');
    await page.locator('input[name="name"]').fill('2028/2029 Genap');
    await page.locator('input[name="start_date"]').fill('2028-02-07');
    await page.locator('input[name="end_date"]').fill('2028-06-30');
    await page.locator('input[name="uts_start"]').fill('2028-04-10');
    await page.locator('input[name="uts_end"]').fill('2028-04-21');
    await page.locator('input[name="uas_start"]').fill('2028-04-15');
    await page.locator('input[name="uas_end"]').fill('2028-04-28');
    await submitForm();
    await expectValidationRejected(page, /Rentang UAS harus dimulai setelah rentang UTS selesai/i);

    // 5. Negatif Periode: Nama melebihi 20 karakter
    await page.goto('/admin/periods/create');
    await bypassHtml5Validation(page, 'main form');
    await page.locator('input[name="name"]').fill('Nama Periode Sangat Panjang Sekali 2029');
    await page.locator('input[name="start_date"]').fill('2028-02-07');
    await page.locator('input[name="end_date"]').fill('2028-06-30');
    await submitForm();
    await expectValidationRejected(page);

    // 6. Positif Periode: Buat periode baru nonaktif
    const pSuffix = Date.now().toString().slice(-4);
    const periodName = `E2E ${pSuffix} Genap`;
    await page.goto('/admin/periods/create');
    await page.locator('input[name="name"]').fill(periodName);
    await page.locator('input[name="start_date"]').fill('2028-02-07');
    await page.locator('input[name="end_date"]').fill('2028-06-23');
    await page.locator('input[name="uts_start"]').fill('2028-03-27');
    await page.locator('input[name="uts_end"]').fill('2028-04-07');
    await page.locator('input[name="uas_start"]').fill('2028-06-05');
    await page.locator('input[name="uas_end"]').fill('2028-06-16');
    const activeSwitch = page.locator('#isActiveCheck');
    if (await activeSwitch.isChecked()) {
      await activeSwitch.uncheck();
    }
    await submitForm();
    await expect(page).toHaveURL(/\/admin\/periods$/);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil ditambahkan/i);

    // Search DataTables pada #periodsTable
    const pSearch = page.locator('#periodsTable_filter input[type="search"]');
    await pSearch.fill('PERIODE_TIDAK_ADA_999');
    await expect(page.locator('#periodsTable tbody')).toContainText(/Tidak ada data yang cocok/i);
    await pSearch.fill(periodName);
    const periodRow = page.locator('#periodsTable tbody tr', { hasText: periodName });
    await expect(periodRow).toBeVisible();

    // Buka halaman Edit Periode -> masuk ke Hari Libur Periode
    await periodRow.locator('a[title="Ubah"]').click();
    await expect(page.locator('h1')).toContainText(periodName);
    await page.locator('a', { hasText: 'Kelola Hari Libur Periode' }).click();
    await expect(page.locator('h1')).toContainText(`Hari Libur Periode: ${periodName}`);

    // 7. CRUD Hari Libur: Negatif (luar rentang, end < start, overlap) & Positif (tambah + hapus)
    await bypassHtml5Validation(page, 'main form');
    await page.locator('input[name="start_date"]').fill('2027-01-01');
    await page.locator('button[type="submit"]', { hasText: 'Simpan Hari Libur' }).click();
    await expectValidationRejected(page, /di dalam rentang periode/i);

    await bypassHtml5Validation(page, 'main form');
    await page.locator('input[name="start_date"]').fill('2028-03-10');
    await page.locator('input[name="end_date"]').fill('2028-03-08');
    await page.locator('button[type="submit"]', { hasText: 'Simpan Hari Libur' }).click();
    await expectValidationRejected(page, /lebih awal dari tanggal mulai/i);

    await page.locator('input[name="start_date"]').fill('2028-03-15');
    await page.locator('input[name="end_date"]').fill('2028-03-16');
    await page.locator('input[name="note"]').fill("Libur Nasional & Cuti Bersama '28");
    await page.locator('button[type="submit"]', { hasText: 'Simpan Hari Libur' }).click();
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Hari libur berhasil ditambahkan/i);

    // Negatif overlap
    await page.locator('input[name="start_date"]').fill('2028-03-16');
    await page.locator('input[name="end_date"]').fill('');
    await page.locator('input[name="note"]').fill('Libur Bentrok');
    await page.locator('button[type="submit"]', { hasText: 'Simpan Hari Libur' }).click();
    await expectValidationRejected(page, /bertabrakan \(overlap\)/i);

    // Hapus hari libur
    await page.locator('form[action*="/holidays/"] button[type="submit"]').first().click();
    await confirmAppDialog(page);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Hari libur berhasil dihapus/i);
  });

  test('5B. CRUD Master Data Ruangan, Mata Kuliah, & Program Studi (/admin/master/*) + Kombinasi Filter & Search', async ({ page }) => {
    await loginAs(page, 'admin');
    const tag = Date.now().toString().slice(-4);
    const submitMain = () => page.locator('main form button[type="submit"]').first().click();

    // ── 1. MASTER RUANGAN LAB (/admin/master/rooms) ──
    await page.goto('/admin/master/rooms/create');
    await bypassHtml5Validation(page, 'main form');
    await submitMain();
    await expectValidationRejected(page);

    // Kode duplikat (ADV1) & kapasitas > 200
    await bypassHtml5Validation(page, 'main form');
    await page.locator('input[name="id"]').fill('ADV1');
    await page.locator('input[name="name"]').fill('Lab Duplikat');
    await page.locator('input[name="capacity"]').fill('250');
    await submitMain();
    await expectValidationRejected(page);

    // Positif tambah ruangan baru + edit + toggle + search
    const roomCode = `RM${tag}`;
    await page.goto('/admin/master/rooms/create');
    await page.locator('input[name="id"]').fill(roomCode);
    await page.locator('input[name="name"]').fill(`Lab Uji ${tag}`);
    await page.locator('input[name="capacity"]').fill('35');
    await submitMain();
    await expect(page).toHaveURL(/\/admin\/master\/rooms$/);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/berhasil ditambahkan/i);

    const roomSearch = page.locator('#masterRoomsTable_filter input[type="search"]');
    await roomSearch.fill('RUANG_TIDAK_ADA_999');
    await expect(page.locator('#masterRoomsTable tbody')).toContainText(/Tidak ada data yang cocok/i);
    await roomSearch.fill(roomCode);
    await expect(page.locator('#masterRoomsTable tbody')).toContainText(`Lab Uji ${tag}`);

    await page.locator('#masterRoomsTable tbody tr', { hasText: roomCode }).getByRole('link', { name: /Ubah/i }).click();
    await page.locator('input[name="name"]').fill(`Lab Uji Edit ${tag}`);
    await submitMain();
    await expect(page).toHaveURL(/\/admin\/master\/rooms$/);

    await page.locator('#masterRoomsTable_filter input[type="search"]').fill(roomCode);
    await page.locator('#masterRoomsTable tbody tr', { hasText: roomCode }).locator('form[action$="/toggle"] button[type="submit"]').click();
    await confirmAppDialog(page);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Status aktif/i);

    // ── 2. MASTER MATA KULIAH (/admin/master/courses) + KOMBINASI FILTER PRODI & STATUS ──
    await page.goto('/admin/master/courses/create');
    await bypassHtml5Validation(page, 'main form');
    await submitMain();
    await expectValidationRejected(page);

    const courseCode = `MKE2E${tag}`;
    await page.goto('/admin/master/courses/create');
    await page.locator('input[name="id"]').fill(courseCode);
    await page.locator('input[name="name"]').fill(`Pengujian Perangkat Lunak ${tag}`);
    await page.locator('select[name="study_program_id"]').selectOption('72');
    await submitMain();
    await expect(page).toHaveURL(/\/admin\/master\/courses$/);

    // Kombinasi Filter Prodi (72) + Status Aktif + Search + Reset
    await page.locator('#courseProdiFilter').selectOption('72');
    await page.locator('#courseStatusFilter').selectOption('Aktif');
    await page.locator('#masterCoursesTable_filter input[type="search"]').fill(courseCode);
    await expect(page.locator('#masterCoursesTable tbody')).toContainText(courseCode);

    await page.locator('#masterCoursesTable_filter input[type="search"]').fill('');
    await page.locator('#btnResetCourseFilter').click();
    await expect(page.locator('#courseProdiFilter')).toHaveValue('');
    await expect(page.locator('#courseStatusFilter')).toHaveValue('');

    await page.locator('#masterCoursesTable_filter input[type="search"]').fill(courseCode);
    await page.locator('#masterCoursesTable tbody tr', { hasText: courseCode }).locator('form[action$="/toggle"] button[type="submit"]').click();
    await confirmAppDialog(page);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Status aktif/i);

    // ── 3. MASTER PROGRAM STUDI (/admin/master/study-programs) ──
    await page.goto('/admin/master/study-programs/create');
    await bypassHtml5Validation(page, 'main form');
    await page.locator('input[name="id"]').fill('72');
    await page.locator('input[name="name"]').fill('Teknik Informatika');
    await submitMain();
    await expectValidationRejected(page);

    const spCode = `E${tag}`;
    await page.goto('/admin/master/study-programs/create');
    await page.locator('input[name="id"]').fill(spCode);
    await page.locator('input[name="name"]').fill(`Prodi E2E ${tag}`);
    await submitMain();
    await expect(page).toHaveURL(/\/admin\/master\/study-programs$/);

    await page.locator('#masterStudyProgramsTable_filter input[type="search"]').fill(spCode);
    await page.locator('#masterStudyProgramsTable tbody tr', { hasText: spCode }).locator('form[action$="/toggle"] button[type="submit"]').click();
    await confirmAppDialog(page);
    await expect(page.locator('#appToastStack .toast-success')).toContainText(/Status aktif/i);
  });

  test('5C. Log Audit (/logs) — Pencarian Nama/Deskripsi & Kombinasi Filter Aksi + Rentang Tanggal + Reset', async ({ page }) => {
    await loginAs(page, 'admin');
    await page.goto('/logs');
    await expect(page.locator('h1')).toContainText('Log Audit');

    const logSearch = page.locator('#logsTable_filter input[type="search"]');
    await logSearch.fill('LOG_TIDAK_MUNGKIN_ADA_99999');
    await expect(page.locator('#logsTable tbody')).toContainText(/Tidak ada data yang cocok/i);

    await logSearch.fill('master');
    await expect(page.locator('#logsTable tbody tr').first()).toBeVisible();
    await logSearch.fill('');

    const actionOpts = await page.locator('#logActionFilter option').all();
    if (actionOpts.length > 1) {
      const firstAction = await actionOpts[1].getAttribute('value');
      await page.locator('#logActionFilter').selectOption(firstAction);
    }
    const todayIso = new Date().toISOString().slice(0, 10);
    await page.locator('#logDateFromFilter').fill('2026-01-01');
    await page.locator('#logDateToFilter').fill(todayIso);
    await page.locator('#logDateToFilter').dispatchEvent('change');
    await expect(page.locator('#btnResetLogFilter')).toBeVisible();

    await page.locator('#btnResetLogFilter').click();
    await expect(page.locator('#btnResetLogFilter')).toBeHidden();
    await expect(page.locator('#logActionFilter')).toHaveValue('');
  });

  test('5D. Audit Route Terdaftar CRUD Section (/sections & /sections/create)', async ({ page }) => {
    await loginAs(page, 'kalab');
    const indexResp = await page.goto('/sections');
    expect(
      indexResp.status(),
      'Route /sections yang terdaftar di routes/web.php seharusnya merespons HTTP 200 tanpa error 500'
    ).toBe(200);

    const createResp = await page.goto('/sections/create');
    expect(
      createResp.status(),
      'Route /sections/create yang terdaftar di routes/web.php seharusnya merespons HTTP 200 tanpa error 500'
    ).toBe(200);
  });
});
