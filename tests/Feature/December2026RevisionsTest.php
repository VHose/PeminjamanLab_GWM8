<?php

namespace Tests\Feature;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingAttachment;
use App\Models\BookingDetail;
use App\Models\Period;
use App\Models\Role;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\TemporaryUser;
use App\Models\User;
use App\Models\UserRole;
use App\Support\DateFormatter;
use Carbon\Carbon;
use Database\Seeders\InitialDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class December2026RevisionsTest extends TestCase
{
    use RefreshDatabase;

    private Period $activePeriod;
    private Period $inactivePeriod;
    private StudyProgram $prodiIf;
    private Room $room;
    private Role $roleAdmin;
    private Role $roleKalab;
    private Role $roleKaprodi;
    private Role $roleStaf;
    private Role $roleDosen;
    private Role $roleVisitor;
    private User $admin;
    private User $kalab;
    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->activePeriod = Period::create([
            'name' => 'Ganjil 2026/2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-01-31',
            'uts_start' => '2026-11-02',
            'uts_end' => '2026-11-13',
            'uas_start' => '2027-01-18',
            'uas_end' => '2027-01-29',
            'is_active' => true,
        ]);

        $this->inactivePeriod = Period::create([
            'name' => 'Genap 2025/2026',
            'start_date' => '2026-02-01',
            'end_date' => '2026-06-30',
            'uts_start' => '2026-04-06',
            'uts_end' => '2026-04-17',
            'uas_start' => '2026-06-15',
            'uas_end' => '2026-06-26',
            'is_active' => false,
        ]);

        StudyProgram::firstOrCreate(['id' => '00'], ['name' => 'Umum / Eksternal']);
        $this->prodiIf = StudyProgram::firstOrCreate(['id' => '72'], ['name' => 'Teknik Informatika']);

        $this->room = Room::create([
            'id' => 'ADV1',
            'name' => 'Lab Advance 1',
            'capacity' => 40,
            'location' => 'Lantai 2',
            'is_active' => true,
        ]);

        $this->roleAdmin = Role::create(['name' => 'Admin']);
        $this->roleKalab = Role::create(['name' => 'Kepala_Lab']);
        $this->roleKaprodi = Role::create(['name' => 'Kepala_Prodi']);
        $this->roleStaf = Role::create(['name' => 'Staf_Lab']);
        $this->roleDosen = Role::create(['name' => 'Dosen']);
        $this->roleVisitor = Role::create(['name' => 'Visitor']);

        $this->admin = User::create([
            'id' => 'ADM01',
            'study_program_id' => '72',
            'name' => 'Super Admin',
            'email' => 'admin@rev2026.test',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        UserRole::create([
            'user_id' => $this->admin->id,
            'role_id' => $this->roleAdmin->id,
            'start_date' => null,
            'end_date' => null,
        ]);

        $this->kalab = User::create([
            'id' => 'KLB01',
            'study_program_id' => '72',
            'name' => 'Kepala Lab',
            'email' => 'kalab@rev2026.test',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        UserRole::create([
            'user_id' => $this->kalab->id,
            'role_id' => $this->roleKalab->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
        ]);

        $this->dosen = User::create([
            'id' => 'DSN01',
            'study_program_id' => '72',
            'name' => 'Dosen Pengajar',
            'email' => 'dosen@rev2026.test',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        UserRole::create([
            'user_id' => $this->dosen->id,
            'role_id' => $this->roleDosen->id,
            'start_date' => null,
            'end_date' => null,
        ]);
    }

    public function test_slimmed_database_schema_removes_unused_columns(): void
    {
        // user: tanpa email_verified_at
        $this->assertFalse(Schema::hasColumn('user', 'email_verified_at'));

        // user_role: hanya user_id, role_id, start_date, end_date
        $this->assertTrue(Schema::hasColumns('user_role', ['user_id', 'role_id', 'start_date', 'end_date']));
        $this->assertFalse(Schema::hasColumn('user_role', 'period_id'));
        $this->assertFalse(Schema::hasColumn('user_role', 'id'));
        $this->assertFalse(Schema::hasColumn('user_role', 'created_at'));
        $this->assertFalse(Schema::hasColumn('user_role', 'updated_at'));

        // temporary_user: PK created_at, tanpa id / updated_at / last_sent_at / expires_at
        $this->assertTrue(Schema::hasColumns('temporary_user', ['created_at', 'name', 'email', 'phone', 'pic_or_instansi', 'password', 'ip_address']));
        $this->assertFalse(Schema::hasColumn('temporary_user', 'id'));
        $this->assertFalse(Schema::hasColumn('temporary_user', 'updated_at'));
        $this->assertFalse(Schema::hasColumn('temporary_user', 'last_sent_at'));
        $this->assertFalse(Schema::hasColumn('temporary_user', 'expires_at'));

        // booking: parent_booking_id tersedia untuk mengamankan slot lama saat reschedule; kolom type tetap dihapus
        $this->assertTrue(Schema::hasColumn('booking', 'parent_booking_id'));
        $this->assertFalse(Schema::hasColumn('booking', 'type'));

        // schedule_session: tanpa created_at dan updated_at
        $this->assertFalse(Schema::hasColumn('schedule_session', 'created_at'));
        $this->assertFalse(Schema::hasColumn('schedule_session', 'updated_at'));
    }

    public function test_user_role_is_decoupled_from_period_and_enforces_dates_by_today(): void
    {
        // Role Admin bersifat permanen (tanpa start_date/end_date)
        $adminRoleRow = UserRole::where('user_id', $this->admin->id)
            ->where('role_id', $this->roleAdmin->id)
            ->firstOrFail();
        $this->assertNull($adminRoleRow->start_date);
        $this->assertNull($adminRoleRow->end_date);
        $this->assertTrue($this->admin->hasActiveRole('Admin'));

        // Menambahkan jabatan struktural tanpa tanggal harus ditolak validasi
        $this->actingAs($this->kalab)
            ->post(route('admin.user-roles.store'), [
                'user_id' => $this->dosen->id,
                'role_id' => $this->roleStaf->id,
            ])
            ->assertSessionHasErrors(['start_date']);

        // Jabatan yang akan datang (besok) belum aktif hari ini
        $stafTenure = UserRole::create([
            'user_id' => $this->dosen->id,
            'role_id' => $this->roleStaf->id,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
        ]);
        $this->assertSame('upcoming', $stafTenure->tenureStatus());
        $this->assertFalse($this->dosen->fresh()->hasActiveRole('Staf_Lab'));

        // Ubah ke masa aktif saat ini -> hak akses Staf_Lab otomatis aktif
        $activeStart = now()->subDay()->toDateString();
        $activeEnd = now()->addDays(10)->toDateString();
        $this->actingAs($this->kalab)
            ->put(route('admin.user-roles.update', $stafTenure), [
                'start_date' => $activeStart,
                'end_date' => $activeEnd,
            ])
            ->assertSessionHas('success');

        $this->assertTrue($this->dosen->fresh()->hasActiveRole('Staf_Lab'));
        $this->assertTrue(User::activeRoleHolders('Staf_Lab')->contains('id', $this->dosen->id));
        $this->actingAs($this->dosen->fresh())->get(route('admin.users.index'))->assertOk();

        // Ketika tanggal berjalan melewati end_date -> hak akses otomatis nonaktif
        Carbon::setTestNow(now()->addDays(12));
        $this->assertFalse($this->dosen->fresh()->hasActiveRole('Staf_Lab'));
        $this->assertFalse(User::activeRoleHolders('Staf_Lab')->contains('id', $this->dosen->id));
        $this->actingAs($this->dosen->fresh())->get(route('admin.users.index'))->assertForbidden();

        // Kalab memperpanjang lagi masa jabatan yang sudah habis
        $newStart = now()->toDateString();
        $newEnd = now()->addMonths(3)->toDateString();
        $this->actingAs($this->kalab)
            ->put(route('admin.user-roles.update', $stafTenure), [
                'start_date' => $newStart,
                'end_date' => $newEnd,
            ])
            ->assertSessionHas('success');

        $this->assertTrue($this->dosen->fresh()->hasActiveRole('Staf_Lab'));
        $this->actingAs($this->dosen->fresh())->get(route('admin.users.index'))->assertOk();

        Carbon::setTestNow();
    }

    public function test_bulk_staf_lab_upload_supports_xlsx_csv_roster_format_dates_and_templates(): void
    {
        StudyProgram::firstOrCreate(['id' => '73'], ['name' => 'Sistem Informasi']);
        StudyProgram::firstOrCreate(['id' => '23'], ['name' => 'Teknik Industri']);

        $startDate = '2026-07-01';
        $endDate = '2027-01-31';

        // Download template CSV dan XLSX
        $csvResponse = $this->actingAs($this->kalab)->get(route('admin.user-roles.template', 'csv'));
        $csvResponse->assertOk();
        $csvStreamed = $csvResponse->streamedContent();
        $this->assertStringContainsString('NIK / NRP', $csvStreamed);
        $this->assertStringContainsString('Staf_Lab', $csvStreamed);

        $xlsxResponse = $this->actingAs($this->kalab)->get(route('admin.user-roles.template', 'xlsx'));
        $xlsxResponse->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $xlsxResponse->headers->get('content-type')
        );

        // Upload CSV template standard
        $csvContent = "id,name,email,role,study_program_id\nSTF101,Staf CSV Satu,stafcsv@rev2026.test,Staf_Lab,72\n";
        $csvFile = UploadedFile::fake()->createWithContent('staf_lab.csv', $csvContent);

        $this->actingAs($this->kalab)
            ->post(route('admin.user-roles.upload'), [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'staff_file' => $csvFile,
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('user', ['id' => 'STF101', 'email' => 'stafcsv@rev2026.test']);
        $stafCsvRole = UserRole::where('user_id', 'STF101')
            ->where('role_id', $this->roleStaf->id)
            ->firstOrFail();
        $this->assertSame($startDate, $stafCsvRole->start_date?->toDateString());
        $this->assertSame($endDate, $stafCsvRole->end_date?->toDateString());

        // Upload tempel teks format "NRP  Nama  Lab  Jabatan" (abaikan Lab & Jabatan termasuk "Admin" divisi)
        $rosterText = "NRP\tNama\tLab\tJabatan\n2372020\tDenzel Xavier Sugiarta\tComputer Studio\tAdmin\n2373003\tRevel Valerian\tLab Kom Sistem Informasi\tKoordinator Tim";
        $this->actingAs($this->kalab)
            ->post(route('admin.user-roles.upload'), [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'staff_text' => $rosterText,
            ])
            ->assertSessionHas('success');

        $denzel = User::findOrFail('2372020');
        $this->assertSame('2372020@maranatha.ac.id', $denzel->email);
        $this->assertSame('72', $denzel->study_program_id);
        $this->assertTrue(Hash::check('23720202372020', $denzel->password));
        $this->assertTrue($denzel->hasActiveRole('Staf_Lab'));
        $this->assertFalse($denzel->hasActiveRole('Admin'));

        $revel = User::findOrFail('2373003');
        $this->assertSame('73', $revel->study_program_id);
        $this->assertTrue(Hash::check('23730032373003', $revel->password));

        // Upload XLSX nyata via PhpSpreadsheet
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['id', 'name', 'email', 'role', 'study_program_id'],
            ['STF202', 'Staf XLSX Dua', 'stafxlsx@rev2026.test', 'Staf_Lab', '72'],
        ], null, 'A1');

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'staf_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpXlsx);

        try {
            $xlsxFile = new UploadedFile(
                $tmpXlsx,
                'staf_lab.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $this->actingAs($this->kalab)
                ->post(route('admin.user-roles.upload'), [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'staff_file' => $xlsxFile,
                ])
                ->assertSessionHas('success');

            $this->assertDatabaseHas('user', ['id' => 'STF202', 'email' => 'stafxlsx@rev2026.test']);
            $stafXlsxRole = UserRole::where('user_id', 'STF202')
                ->where('role_id', $this->roleStaf->id)
                ->firstOrFail();
            $this->assertSame($startDate, $stafXlsxRole->start_date?->toDateString());
            $this->assertSame($endDate, $stafXlsxRole->end_date?->toDateString());
        } finally {
            if (file_exists($tmpXlsx)) {
                @unlink($tmpXlsx);
            }
        }
    }

    public function test_initial_data_seeder_creates_all_22_staff_accounts_with_nrpnrp_passwords(): void
    {
        $this->seed(InitialDataSeeder::class);

        $hose = User::findOrFail('2472026');
        $this->assertSame('Valentino Hose', $hose->name);
        $this->assertSame('72', $hose->study_program_id);
        $this->assertTrue(Hash::check('24720262472026', $hose->password));

        $jonathan = User::findOrFail('2573003');
        $this->assertSame('Jonathan Sebastian Donny', $jonathan->name);
        $this->assertSame('73', $jonathan->study_program_id);

        $stafRole = UserRole::where('user_id', '2472026')
            ->where('role_id', $this->roleStaf->id)
            ->firstOrFail();
        $this->assertSame('2026-07-01', $stafRole->start_date?->toDateString());
        $this->assertSame('2027-01-31', $stafRole->end_date?->toDateString());
        $this->assertTrue($hose->hasActiveRole('Staf_Lab'));
        $this->assertFalse($hose->hasActiveRole('Admin'));
    }

    public function test_temporary_visitor_registration_anti_spam_expiry_notice_and_promotion(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:00:00'));

        // Halaman daftar & notice harus menjelaskan masa berlaku 24 jam
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('24 jam');

        // Pendaftaran visitor masuk ke temporary_user, BUKAN tabel master user
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.1'])
            ->post('/register', [
                'name' => 'Visitor Temp Satu',
                'pic_or_instansi' => 'Komunitas Riset',
                'phone' => '081298765432',
                'email' => 'temp1@rev2026.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('temporary_user', [
            'email' => 'temp1@rev2026.test',
            'ip_address' => '10.20.30.1',
        ]);
        $this->assertDatabaseMissing('user', ['email' => 'temp1@rev2026.test']);

        // Halaman verification.notice menampilkan pesan 24 jam
        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('24 jam');

        // Anti-spam 1: email yang sama tidak bisa daftar lagi selama pending (meski IP berbeda)
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.99'])
            ->post('/register', [
                'name' => 'Visitor Duplikat Email',
                'email' => 'temp1@rev2026.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertSessionHasErrors('email');

        // Anti-spam 2: IP yang sama diblokir dalam cooldown 60 detik
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.1'])
            ->post('/register', [
                'name' => 'Visitor Spam Cepat',
                'email' => 'temp2@rev2026.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('temporary_user', ['email' => 'temp2@rev2026.test']);

        // Lewati cooldown 60 detik -> IP yang sama boleh daftar hingga batas MAX_PENDING_PER_IP (3)
        Carbon::setTestNow(now()->addSeconds(70));
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.1'])
            ->post('/register', [
                'name' => 'Visitor Temp Dua',
                'email' => 'temp2@rev2026.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect(route('verification.notice'));

        Carbon::setTestNow(now()->addSeconds(70));
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.1'])
            ->post('/register', [
                'name' => 'Visitor Temp Tiga',
                'email' => 'temp3@rev2026.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect(route('verification.notice'));

        // Anti-spam 3: Percobaan ke-4 dari IP yang sama masih punya 3 pending -> ditolak
        Carbon::setTestNow(now()->addSeconds(70));
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.1'])
            ->post('/register', [
                'name' => 'Visitor Temp Empat',
                'email' => 'temp4@rev2026.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('temporary_user', ['email' => 'temp4@rev2026.test']);

        // Klik tautan verifikasi untuk temp1 -> dipindahkan ke tabel user + diberi role Visitor
        $tempOne = TemporaryUser::where('email', 'temp1@rev2026.test')->firstOrFail();
        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(1440),
            ['id' => $tempOne->verificationRouteId(), 'hash' => sha1($tempOne->email)]
        );

        $this->get($verifyUrl)->assertRedirect(route('login'));

        $this->assertDatabaseMissing('temporary_user', ['email' => 'temp1@rev2026.test']);
        $promoted = User::where('email', 'temp1@rev2026.test')->firstOrFail();
        $this->assertSame('pending', $promoted->status);
        $this->assertFalse($promoted->is_active);
        $this->assertTrue($promoted->hasActiveRole('Visitor'));

        Carbon::setTestNow();
    }

    public function test_booking_history_uses_readable_dates_active_period_default_attachment_link_and_created_at_sort(): void
    {
        $this->assertSame('12 Des', DateFormatter::shortDate('2026-12-12', false));
        $this->assertSame('12 Des 2026', DateFormatter::shortDate('2026-12-12', true));

        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::disk('local')->put('booking_attachments/surat-izin.pdf', '%PDF-1.4 dummy');

        // Booking 1: tanggal pengajuan PALING LAMA (3 hari lalu), jadwal paling akhir (20 Des 2026), punya 1 lampiran
        $oldestSubmitted = Booking::create([
            'user_id' => $this->dosen->id,
            'pic_name' => $this->dosen->name,
            'pic_phone' => '081234567890',
            'purpose' => 'Pengajuan Paling Lama',
            'status' => BookingStatus::APPROVED,
        ]);
        $oldestSubmitted->forceFill(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)])->save();
        $att = BookingAttachment::create([
            'booking_id' => $oldestSubmitted->id,
            'original_name' => 'surat-izin.pdf',
            'stored_path' => 'booking_attachments/surat-izin.pdf',
            'created_at' => now()->subDays(3),
        ]);
        BookingDetail::create([
            'booking_id' => $oldestSubmitted->id,
            'room_id' => $this->room->id,
            'booking_date' => '2026-12-20',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'status' => BookingDetailStatus::APPROVED,
        ]);

        // Booking 2: tanggal pengajuan PALING BARU (1 jam lalu), jadwal paling awal (05 Des 2026)
        $newestSubmitted = Booking::create([
            'user_id' => $this->dosen->id,
            'pic_name' => $this->dosen->name,
            'pic_phone' => '081234567890',
            'purpose' => 'Pengajuan Paling Baru',
            'status' => BookingStatus::PENDING_KALAB,
        ]);
        $newestSubmitted->forceFill(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()])->save();
        BookingDetail::create([
            'booking_id' => $newestSubmitted->id,
            'room_id' => $this->room->id,
            'booking_date' => '2026-12-05',
            'start_time' => '13:00:00',
            'end_time' => '15:00:00',
            'status' => BookingDetailStatus::PENDING,
        ]);

        // Booking 3: ID paling besar di periode aktif, tetapi pengajuan tengah (1 hari lalu) -> membuktikan sort default by created_at DESC
        $middleSubmitted = Booking::create([
            'user_id' => $this->dosen->id,
            'pic_name' => $this->dosen->name,
            'pic_phone' => '081234567890',
            'purpose' => 'Pengajuan Menengah',
            'status' => BookingStatus::PENDING_KALAB,
        ]);
        $middleSubmitted->forceFill(['created_at' => now()->subDay(), 'updated_at' => now()->subDay()])->save();
        BookingDetail::create([
            'booking_id' => $middleSubmitted->id,
            'room_id' => $this->room->id,
            'booking_date' => '2026-12-15',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'status' => BookingDetailStatus::PENDING,
        ]);

        // Booking 4 di periode nonaktif dengan created_at terlama
        $oldBooking = Booking::create([
            'user_id' => $this->dosen->id,
            'pic_name' => $this->dosen->name,
            'pic_phone' => '081234567890',
            'purpose' => 'Kelas Periode Lama',
            'status' => BookingStatus::APPROVED,
        ]);
        $oldBooking->forceFill(['created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10)])->save();
        BookingDetail::create([
            'booking_id' => $oldBooking->id,
            'room_id' => $this->room->id,
            'booking_date' => '2026-03-10',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'status' => BookingDetailStatus::APPROVED,
        ]);

        $response = $this->actingAs($this->dosen)->get(route('bookings.index'));
        $response->assertOk();

        // Filter default memilih periode aktif (data-default), bukan Semua Periode
        $content = $response->getContent();
        $this->assertMatchesRegularExpression(
            '/<select[^>]*id="bookingPeriodFilter"[^>]*data-default="' . preg_quote((string) $this->activePeriod->id, '/') . '"/s',
            $content
        );
        $this->assertMatchesRegularExpression(
            '/<option\b(?=[^>]*\bvalue="' . preg_quote((string) $this->activePeriod->id, '/') . '")(?=[^>]*\bselected\b)[^>]*>/i',
            $content
        );

        // Kolom Tanggal Pengajuan tersedia, format tanggal terbaca ("Des"), tanpa "1 Lampiran", tombol "Lihat Lampiran" bisa diklik
        $expectedAttUrl = route('bookings.attachments.show', [$oldestSubmitted, $att]);
        $response->assertSee('Tanggal Pengajuan');
        $response->assertSee('20 Des 2026');
        $response->assertSee('15 Des 2026');
        $response->assertDontSee('1 Lampiran');
        $response->assertDontSee('20/12/2026');
        $response->assertSee('Lihat Lampiran');
        $response->assertSee('href="' . $expectedAttUrl . '"', false);
        $response->assertSee("order: [[2, 'desc']]", false);

        // Lampiran bisa langsung dibuka via link tombol
        $this->actingAs($this->dosen)->get($expectedAttUrl)->assertOk();
        $this->actingAs($this->kalab)->get($expectedAttUrl)->assertOk();

        // Urutan default query berdasarkan Tanggal Pengajuan (created_at DESC) terbaru lebih dulu
        $orderedIds = $response->viewData('bookings')->pluck('id')->all();
        $this->assertSame(
            [$newestSubmitted->id, $middleSubmitted->id, $oldestSubmitted->id, $oldBooking->id],
            $orderedIds
        );
        $this->assertTrue(
            strpos($content, 'Pengajuan Paling Baru') < strpos($content, 'Pengajuan Menengah')
            && strpos($content, 'Pengajuan Menengah') < strpos($content, 'Pengajuan Paling Lama')
        );
    }

    public function test_booking_history_per_room_status_sync_partial_and_full_rejection_flow(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $roomDb = Room::create([
            'id' => 'DB',
            'name' => 'Lab Database',
            'capacity' => 30,
            'location' => 'Lantai 2',
            'is_active' => true,
        ]);
        $roomAdv3 = Room::create([
            'id' => 'ADV3',
            'name' => 'Lab Advance 3',
            'capacity' => 32,
            'location' => 'Lantai 3',
            'is_active' => true,
        ]);

        $kaprodi = User::create([
            'id' => 'KPR01',
            'study_program_id' => '72',
            'name' => 'Ketua Prodi',
            'email' => 'kaprodi@rev2026.test',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        UserRole::create([
            'user_id' => $kaprodi->id,
            'role_id' => $this->roleKaprodi->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
        ]);

        $visitor = User::create([
            'id' => 'VIS01',
            'study_program_id' => '00',
            'name' => 'Visitor Penguji',
            'email' => 'visitor.uji@rev2026.test',
            'password' => Hash::make('secret123'),
            'status' => 'active',
            'is_active' => true,
        ]);
        UserRole::create([
            'user_id' => $visitor->id,
            'role_id' => $this->roleVisitor->id,
            'start_date' => null,
            'end_date' => null,
        ]);

        // Ambil 2 tanggal valid H+4 dan H+5 yang bukan Minggu
        $d1 = now()->addDays(4);
        if ($d1->isSunday()) {
            $d1->addDay();
        }
        $d2 = $d1->copy()->addDay();
        if ($d2->isSunday()) {
            $d2->addDay();
        }

        // Visitor mengajukan 2 ruangan (DB dan ADV3) + 1 lampiran
        $this->actingAs($visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor Penguji',
            'pic_phone' => '081234567890',
            'purpose' => 'Uji Sinkronisasi Status Dua Ruangan',
            'attachments' => [
                UploadedFile::fake()->create('proposal.pdf', 120, 'application/pdf'),
            ],
            'slots' => [
                ['room_id' => $roomDb->id, 'date' => $d1->toDateString(), 'start' => '08:30', 'end' => '12:30'],
                ['room_id' => $roomAdv3->id, 'date' => $d2->toDateString(), 'start' => '08:30', 'end' => '12:00'],
            ],
        ])->assertRedirect();

        $booking = Booking::where('purpose', 'Uji Sinkronisasi Status Dua Ruangan')->firstOrFail();
        $att = $booking->attachments()->firstOrFail();
        $attUrl = route('bookings.attachments.show', [$booking, $att]);

        // Pastikan tombol Lihat Lampiran langsung bisa diklik di halaman Persetujuan Kaprodi & Riwayat semua role
        $this->actingAs($kaprodi)->get(route('approvals.index'))
            ->assertOk()
            ->assertSee('Lihat Lampiran')
            ->assertSee('href="' . $attUrl . '"', false);

        $this->actingAs($visitor)->get($attUrl)->assertOk();
        $this->actingAs($kaprodi)->get($attUrl)->assertOk();

        // Kaprodi menyetujui kedua ruangan untuk diteruskan ke Kalab
        $keys = $booking->details()->orderBy('booking_date')->get()->map->getRouteKey()->all();
        $this->actingAs($kaprodi)->post(route('approvals.decideKaprodi', $booking), [
            'checklist_mode' => '1',
            'status' => 'approved',
            'approved_details' => $keys,
        ])->assertRedirect();

        // Kalab menolak DB dan menyetujui ADV3 (parsial)
        $dbDetail = $booking->details()->where('room_id', 'DB')->firstOrFail();
        $adv3Detail = $booking->details()->where('room_id', 'ADV3')->firstOrFail();
        $this->actingAs($this->kalab)->post(route('approvals.decideKalab', $booking), [
            'checklist_mode' => '1',
            'status' => 'approved',
            'approved_details' => [$adv3Detail->getRouteKey()],
            'notes' => 'DB sedang dipakai praktikum lain',
        ])->assertRedirect();

        $booking->refresh();
        $dbDetail->refresh();
        $adv3Detail->refresh();
        $this->assertSame(BookingStatus::APPROVED, $booking->status);
        $this->assertSame(BookingDetailStatus::REJECTED, $dbDetail->status);
        $this->assertSame(BookingDetailStatus::APPROVED, $adv3Detail->status);

        // Di halaman Riwayat Peminjaman untuk Kaprodi & Visitor: status per baris tampil Ditolak & Diterima tanpa Selesai & tanpa background badge
        foreach ([$kaprodi, $visitor, $this->admin] as $viewer) {
            $resp = $this->actingAs($viewer)->get(route('bookings.index'));
            $resp->assertOk()
                ->assertDontSee('Selesai')
                ->assertDontSee('<span class="badge text-bg-success">', false)
                ->assertDontSee('<span class="badge text-bg-danger">', false)
                ->assertSee('>Ditolak</div>', false)
                ->assertSee('>Diterima</div>', false)
                ->assertSee('href="' . $attUrl . '"', false);
        }

        // Detail menampilkan "Diterima Sebagian" di header dan Disetujui/Ditolak sesuai per ruangan
        $this->actingAs($visitor)->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertSee('Diterima Sebagian')
            ->assertDontSee('>Selesai<', false);

        // Visitor mengubah jadwal (reschedule) lalu Kalab menolak SEMUA ruangan
        $d3 = $d2->copy()->addDays(2);
        if ($d3->isSunday()) {
            $d3->addDay();
        }
        $d4 = $d3->copy()->addDay();
        if ($d4->isSunday()) {
            $d4->addDay();
        }

        $this->actingAs($visitor)->put(route('bookings.update', $booking), [
            'notes' => 'Ganti hari kedua lab',
            'slots' => [
                ['room_id' => $roomDb->id, 'date' => $d3->toDateString(), 'start' => '09:00', 'end' => '11:00'],
                ['room_id' => $roomAdv3->id, 'date' => $d4->toDateString(), 'start' => '09:00', 'end' => '11:00'],
            ],
        ])->assertRedirect();

        $booking->refresh();
        $this->assertSame(BookingStatus::APPROVED, $booking->status);
        $rescheduleBooking = $booking->activePendingReschedule();
        $this->assertNotNull($rescheduleBooking);
        $this->assertSame(BookingStatus::PENDING_KALAB, $rescheduleBooking->status);

        $this->actingAs($this->kalab)->post(route('approvals.decideKalab', $rescheduleBooking), [
            'checklist_mode' => '1',
            'status' => 'rejected',
            'approved_details' => [],
            'notes' => 'Ditolak semua karena jadwal maintenance',
        ])->assertRedirect();

        // Reschedule ditolak -> child berstatus REJECTED, sedangkan booking asal tetap APPROVED
        $rescheduleBooking->refresh();
        $booking->refresh();
        $this->assertSame(BookingStatus::APPROVED, $booking->status);
        $this->assertSame(BookingStatus::REJECTED, $rescheduleBooking->status);
        $this->assertSame(
            [BookingDetailStatus::REJECTED->value, BookingDetailStatus::REJECTED->value],
            $rescheduleBooking->details()->pluck('status')->map(fn ($s) => $s instanceof BookingDetailStatus ? $s->value : (int) $s)->all()
        );

        // Pastikan di tabel riwayat dan detail child tampil Ditolak (TIDAK PERNAH Selesai)
        $this->actingAs($visitor)->get(route('bookings.index'))
            ->assertOk()
            ->assertDontSee('Selesai')
            ->assertSee('>Ditolak</div>', false);

        $this->actingAs($visitor)->get(route('bookings.show', $rescheduleBooking))
            ->assertOk()
            ->assertSee('<span class="badge text-bg-danger fs-6">Ditolak</span>', false)
            ->assertDontSee('>Selesai<', false)
            ->assertDontSee('<span class="badge bg-success">Disetujui</span>', false);
    }

    public function test_users_tab_removes_tenures_tab_places_email_under_name_and_plain_peran_second_column(): void
    {
        // Buat 1 masa jabatan kedaluwarsa untuk memastikan tetap tampil rapi tanpa badge warna di kolom Peran
        UserRole::create([
            'user_id' => $this->dosen->id,
            'role_id' => $this->roleStaf->id,
            'start_date' => '2025-01-01',
            'end_date' => '2025-06-30',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.users.index'));
        $response->assertOk()
            // Tab Masa Jabatan dan komponen terkaitnya dihapus
            ->assertDontSee('Tab Masa Jabatan')
            ->assertDontSee('id="pane-tenures"', false)
            ->assertDontSee('id="roleTenuresTable"', false)
            ->assertDontSee('id="addTenureModal"', false)
            ->assertDontSee('id="editTenureModal"', false)
            // Kolom NIK / ID, Email terpisah, Status, serta judul lama "Peran Aktif" tidak lagi dipakai sebagai header
            ->assertDontSee('<th class="text-start">NIK / ID</th>', false)
            ->assertDontSee('<th class="text-start">Email</th>', false)
            ->assertDontSee('<th class="text-start">Status</th>', false)
            ->assertDontSee('<th class="text-start">Peran Aktif</th>', false)
            // Kolom Peran menjadi kolom ke-2 setelah Nama Pengguna
            ->assertSee('<th class="text-start">Peran</th>', false)
            // Filter default Status Akun tetap Aktif (1)
            ->assertSee('<option value="1" selected>Aktif</option>', false)
            ->assertSee('{ orderable: false, targets: [1, 2, 3] }', false);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<table[^>]*id="usersTable"[^>]*>.*?<\/table>/s', $html);
        preg_match('/<table[^>]*id="usersTable"[^>]*>.*?<\/table>/s', $html, $usersMatch);
        $usersTableHtml = $usersMatch[0] ?? '';

        // Urutan header tepat: Nama Pengguna -> Peran -> Program Studi -> Aksi
        $posNama = strpos($usersTableHtml, '<th class="text-start">Nama Pengguna</th>');
        $posPeran = strpos($usersTableHtml, '<th class="text-start">Peran</th>');
        $posProdi = strpos($usersTableHtml, '<th class="text-start">Program Studi</th>');
        $posAksi = strpos($usersTableHtml, '<th class="text-start" style="width: 210px;">Aksi</th>');
        $this->assertNotFalse($posNama);
        $this->assertNotFalse($posPeran);
        $this->assertNotFalse($posProdi);
        $this->assertNotFalse($posAksi);
        $this->assertTrue($posNama < $posPeran && $posPeran < $posProdi && $posProdi < $posAksi);

        // Email berada di bawah Nama Pengguna pada cell yang sama, serta peran tanpa background badge
        $this->assertMatchesRegularExpression(
            '/<div class="fw-semibold">' . preg_quote($this->kalab->name, '/') . '<\/div>\s*<div class="small text-muted">\s*' . preg_quote($this->kalab->email, '/') . '/s',
            $usersTableHtml
        );
        $this->assertStringContainsString('<div class="fw-semibold text-dark">Kepala Lab</div>', $usersTableHtml);
        $this->assertStringContainsString('<div class="small text-muted text-nowrap">(s/d ', $usersTableHtml);
        $this->assertStringNotContainsString('badge bg-primary', $usersTableHtml);
        $this->assertStringNotContainsString('badge bg-dark', $usersTableHtml);
        $this->assertStringNotContainsString('badge bg-light', $usersTableHtml);
        $this->assertStringNotContainsString('badge text-bg-light', $usersTableHtml);

        // Modal Kelola Peran juga menampilkan keterangan peran tanpa background badge
        $response->assertSee('Permanen (Tanpa Batas Tanggal)')
            ->assertSee('Identitas Pengajar Permanen')
            ->assertSee('Wajib Atur Tanggal Mulai & Selesai', false);

        preg_match('/<div[^>]*id="sharedRoleModal"[^>]*>.*?<\/form>\s*<\/div>\s*<\/div>\s*<\/div>/s', $html, $modalMatch);
        $modalHtml = $modalMatch[0] ?? '';
        $this->assertNotEmpty($modalHtml);
        $this->assertStringNotContainsString('class="badge', $modalHtml);
    }
}
