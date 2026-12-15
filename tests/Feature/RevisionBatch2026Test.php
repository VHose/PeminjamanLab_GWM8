<?php

namespace Tests\Feature;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Enums\ScheduleType;
use App\Models\Booking;
use App\Models\Course;
use App\Models\Period;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\ScheduleSession;
use App\Models\StudyProgram;
use App\Models\TemporaryUser;
use App\Models\User;
use App\Models\UserRole;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RevisionBatch2026Test extends TestCase
{
    use RefreshDatabase;

    private Period $period;
    private Room $adv1;
    private Room $prog1;
    private User $admin;
    private User $kalab;
    private User $kaprodi;
    private User $staff;
    private User $dosen;
    private User $visitor;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');

        StudyProgram::firstOrCreate(
            ['id' => '00'],
            ['name' => 'Umum', 'color_hex' => '#E2E3E5', 'is_active' => true]
        );
        StudyProgram::create([
            'id' => '72',
            'name' => 'Teknik Informatika',
            'color_hex' => '#FFF3B0',
            'is_active' => true,
        ]);

        $this->period = Period::create([
            'name' => '2026/2027 Ganjil',
            'start_date' => '2026-09-14',
            'end_date' => '2027-01-29',
            'uts_start' => '2026-11-02',
            'uts_end' => '2026-11-13',
            'uas_start' => '2027-01-18',
            'uas_end' => '2027-01-29',
            'is_active' => true,
        ]);

        $this->adv1 = Room::create(['id' => 'ADV1', 'name' => 'Lab ADV 1', 'capacity' => 32, 'is_active' => true]);
        $this->prog1 = Room::create(['id' => 'PROG1', 'name' => 'Lab Prog 1', 'capacity' => 40, 'is_active' => true]);

        $roleAdmin = Role::create(['name' => 'Admin']);
        $roleKalab = Role::create(['name' => 'Kepala_Lab']);
        $roleKaprodi = Role::create(['name' => 'Kepala_Prodi']);
        $roleStaff = Role::create(['name' => 'Staf_Lab']);
        $roleDosen = Role::create(['name' => 'Dosen']);
        $roleVisitor = Role::create(['name' => 'Visitor']);

        $this->admin = $this->createUserWithRole('ADM01', 'Admin Lab', 'admin@rev.test', $roleAdmin);
        $this->kalab = $this->createUserWithRole('KLB01', 'Kepala Lab', 'kalab@rev.test', $roleKalab, '72');
        $this->kaprodi = $this->createUserWithRole('KPR01', 'Kaprodi TI', 'kaprodi@rev.test', $roleKaprodi, '72');
        $this->staff = $this->createUserWithRole('STF01', 'Staf Lab', 'staf@rev.test', $roleStaff, '72');
        $this->dosen = $this->createUserWithRole('720140', 'Dosen TI', 'dosen@rev.test', $roleDosen, '72');
        $this->visitor = $this->createUserWithRole('V000001', 'Visitor Aktif', 'visitor@rev.test', $roleVisitor, '00', 'HIMA TI');
    }

    private function createUserWithRole(
        string $id,
        string $name,
        string $email,
        Role $role,
        string $prodiId = '00',
        ?string $instansi = null
    ): User {
        $user = User::create([
            'id' => $id,
            'study_program_id' => $prodiId,
            'name' => $name,
            'email' => $email,
            'phone' => '08123456789',
            'pic_or_instansi' => $instansi,
            'password' => Hash::make('password123'),
            'status' => 'active',
            'is_active' => true,
        ]);

        UserRole::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'period_id' => $this->period->id,
        ]);

        return $user;
    }

    public function test_dosen_schedule_is_strictly_view_only_on_grid_and_endpoints(): void
    {
        $course = Course::create(['id' => 'IN101', 'study_program_id' => '72', 'name' => 'Algoritma', 'is_active' => true]);
        $sched = Schedule::create([
            'period_id' => $this->period->id,
            'course_id' => $course->id,
            'class_code' => 'A',
            'type' => ScheduleType::THEORY,
            'day_of_week' => 1,
            'user_id' => $this->dosen->id,
            'room_id' => $this->adv1->id,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ]);
        $this->period->generateScheduleSessions();

        // Dosen melihat jadwalnya di grid, tetapi tanpa kontrol switch/edit maupun modal override
        $grid = $this->actingAs($this->dosen)->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 1,
            'day' => 1,
        ]));
        $grid->assertOk()
            ->assertSee('Algoritma')
            ->assertDontSee("toggle-{$sched->id}-1", false)
            ->assertDontSee('id="overrideSessionModal"', false);

        // Dosen ditolak 403 pada endpoint toggle dan override
        $this->actingAs($this->dosen)
            ->post(route('admin.schedule-sessions.toggle', [$sched->id, 1]))
            ->assertForbidden();
        $this->actingAs($this->dosen)
            ->patch(route('admin.schedule-sessions.update', [$sched->id, 1]), ['room_id' => 'PROG1'])
            ->assertForbidden();

        // Staf Lab tetap bisa toggle & override
        $this->actingAs($this->staff)
            ->post(route('admin.schedule-sessions.toggle', [$sched->id, 1]))
            ->assertRedirect();
        $this->assertFalse(ScheduleSession::where('schedule_id', $sched->id)->where('week_no', 1)->firstOrFail()->is_active);
    }

    public function test_dosen_weekday_booking_is_auto_approved_immediately(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00')); // Senin

        $resp = $this->actingAs($this->dosen)->post(route('bookings.store'), [
            'pic_name' => 'Dosen TI',
            'pic_phone' => '08123456789',
            'purpose' => 'Kuliah Pengganti',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => '2026-12-07', 'start' => '14:00', 'end' => '16:00'],
                ['room_id' => 'PROG1', 'date' => '2026-12-08', 'start' => '10:00', 'end' => '12:00'],
            ],
        ]);

        $booking = Booking::where('user_id', $this->dosen->id)->firstOrFail();
        $resp->assertRedirect(route('bookings.show', $booking));

        $this->assertSame(BookingStatus::APPROVED, $booking->status);
        $this->assertCount(2, $booking->details);
        foreach ($booking->details as $detail) {
            $this->assertSame(BookingDetailStatus::APPROVED, $detail->status);
        }

        Carbon::setTestNow();
    }

    public function test_dosen_saturday_booking_requires_kaprodi_then_kalab_approval(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00')); // Senin
        $saturday = '2026-12-12'; // Sabtu

        $resp = $this->actingAs($this->dosen)->post(route('bookings.store'), [
            'pic_name' => 'Dosen TI',
            'pic_phone' => '08123456789',
            'purpose' => 'Seminar Hari Sabtu',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $saturday, 'start' => '09:00', 'end' => '12:00'],
            ],
        ]);

        $booking = Booking::where('user_id', $this->dosen->id)->latest('id')->firstOrFail();
        $resp->assertRedirect(route('bookings.show', $booking));

        // Sabtu wajib lewat Kaprodi dulu meskipun peminjamnya Dosen
        $this->assertSame(BookingStatus::PENDING_KAPRODI, $booking->status);
        $this->assertSame(BookingDetailStatus::PENDING, $booking->details()->firstOrFail()->status);

        Carbon::setTestNow();
    }

    public function test_visitor_h_minus_2_uses_calendar_days_and_internal_is_exempt(): void
    {
        // Hari Senin jam 18:00 -> Visitor sudah BOLEH meminjam hari Rabu jam 07:00 (H-2 kalender)
        Carbon::setTestNow(Carbon::parse('2026-12-07 18:00:00'));

        // Visitor coba Selasa (H-1) -> Ditolak
        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor Aktif',
            'pic_phone' => '08123456789',
            'purpose' => 'Acara Selasa H-1',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => '2026-12-08', 'start' => '19:00', 'end' => '21:00'],
            ],
        ])->assertSessionHasErrors('slots');

        // Visitor coba Rabu 07:00 (H-2 kalender, < 48 jam) -> DITERIMA!
        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor Aktif',
            'pic_phone' => '08123456789',
            'purpose' => 'Acara Rabu Pagi H-2',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => '2026-12-09', 'start' => '07:00', 'end' => '09:00'],
            ],
        ])->assertSessionHasNoErrors();

        // Internal (Dosen) bebas aturan H-2 -> bisa meminjam hari ini (Senin 19:00-21:00)
        $this->actingAs($this->dosen)->post(route('bookings.store'), [
            'pic_name' => 'Dosen TI',
            'pic_phone' => '08123456789',
            'purpose' => 'Kebutuhan Mendadak Hari Ini',
            'slots' => [
                ['room_id' => 'PROG1', 'date' => '2026-12-07', 'start' => '19:00', 'end' => '21:00'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            BookingStatus::APPROVED,
            Booking::where('purpose', 'Kebutuhan Mendadak Hari Ini')->firstOrFail()->status
        );

        Carbon::setTestNow();
    }

    public function test_24_hour_queue_locking_blocks_queue_2_and_releases_after_24h_or_rejection(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 10:00:00'));

        // Antrean #1 diajukan jam 10:00 (masih PENDING_KAPRODI)
        $b1 = Booking::create([
            'user_id' => $this->visitor->id,
            'pic_name' => 'Pemohon Pertama',
            'pic_phone' => '0811111111',
            'purpose' => 'Acara Antrean 1',
            'status' => BookingStatus::PENDING_KAPRODI,
        ]);
        $d1 = $b1->details()->create([
            'room_id' => 'ADV1',
            'booking_date' => '2026-12-16',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'status' => BookingDetailStatus::PENDING,
        ]);

        // Antrean #2 diajukan jam 10:30 pada slot yang sama, misalnya sudah di PENDING_KALAB (race condition)
        $b2 = Booking::create([
            'user_id' => $this->visitor->id,
            'pic_name' => 'Pemohon Kedua',
            'pic_phone' => '0822222222',
            'purpose' => 'Acara Antrean 2',
            'status' => BookingStatus::PENDING_KALAB,
        ]);
        $d2 = $b2->details()->create([
            'room_id' => 'ADV1',
            'booking_date' => '2026-12-16',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'status' => BookingDetailStatus::PENDING,
        ]);

        // Kalab mencoba menyetujui Antrean #2 sementara Antrean #1 masih terkunci (< 24 jam) -> DITOLAK!
        $this->actingAs($this->kalab)->post(route('approvals.decideKalab', $b2), [
            'checklist_mode' => '1',
            'approved_details' => [$d2->getRouteKey()],
        ])->assertSessionHasErrors('status');
        $this->assertSame(BookingStatus::PENDING_KALAB, $b2->fresh()->status);

        // Kaprodi juga tidak bisa meloloskan Antrean #3 jika Antrean #1 terkunci
        $b3 = Booking::create([
            'user_id' => $this->visitor->id,
            'pic_name' => 'Pemohon Ketiga',
            'pic_phone' => '0833333333',
            'purpose' => 'Acara Antrean 3',
            'status' => BookingStatus::PENDING_KAPRODI,
        ]);
        $d3 = $b3->details()->create([
            'room_id' => 'ADV1',
            'booking_date' => '2026-12-16',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'status' => BookingDetailStatus::PENDING,
        ]);
        $this->actingAs($this->kaprodi)->post(route('approvals.decideKaprodi', $b3), [
            'checklist_mode' => '1',
            'approved_details' => [$d3->getRouteKey()],
        ])->assertSessionHasErrors('status');

        // Setelah 24 jam lebih (25 jam kemudian), lock Antrean #1 lepas sehingga Antrean #2 bisa disetujui
        Carbon::setTestNow(Carbon::parse('2026-12-08 11:00:00'));

        $this->actingAs($this->kalab)->post(route('approvals.decideKalab', $b2), [
            'checklist_mode' => '1',
            'approved_details' => [$d2->getRouteKey()],
        ])->assertRedirect(route('approvals.index'))
          ->assertSessionHasNoErrors();

        $this->assertSame(BookingStatus::APPROVED, $b2->fresh()->status);
        $this->assertSame(BookingDetailStatus::APPROVED, $d2->fresh()->status);
        $this->assertSame(BookingStatus::PENDING_KAPRODI, $b1->fresh()->status);

        Carbon::setTestNow();
    }

    public function test_multi_room_single_transaction_and_checklist_partial_approval_on_detail_page(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00'));

        // Visitor mengajukan 2 ruangan sekaligus -> tersimpan sebagai 1 transaksi Booking
        $resp = $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Panitia Seminar',
            'pic_phone' => '08123456789',
            'purpose' => 'Seminar Nasional 2 Ruangan',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => '2026-12-14', 'start' => '08:00', 'end' => '10:00'],
                ['room_id' => 'PROG1', 'date' => '2026-12-14', 'start' => '08:00', 'end' => '10:00'],
            ],
        ]);

        $booking = Booking::where('purpose', 'Seminar Nasional 2 Ruangan')->firstOrFail();
        $resp->assertRedirect(route('bookings.show', $booking));
        $this->assertCount(2, $booking->details);

        $dAdv = $booking->details()->where('room_id', 'ADV1')->firstOrFail();
        $dProg = $booking->details()->where('room_id', 'PROG1')->firstOrFail();

        // Halaman detail menampilkan form checklist bagi Kaprodi
        $this->actingAs($this->kaprodi)->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertSee('checklist_mode')
            ->assertSee($dAdv->getRouteKey())
            ->assertSee($dProg->getRouteKey());

        // Kaprodi menyetujui keduanya via checklist
        $this->actingAs($this->kaprodi)->post(route('approvals.decideKaprodi', $booking), [
            'checklist_mode' => '1',
            'approved_details' => [$dAdv->getRouteKey(), $dProg->getRouteKey()],
        ])->assertRedirect(route('approvals.index'));

        $this->assertSame(BookingStatus::PENDING_KALAB, $booking->fresh()->status);

        // Kalab mencentang ADV1 saja dan menolak PROG1 tanpa alasan -> gagal validasi notes
        $this->actingAs($this->kalab)->post(route('approvals.decideKalab', $booking), [
            'checklist_mode' => '1',
            'approved_details' => [$dAdv->getRouteKey()],
            'notes' => '',
        ])->assertSessionHasErrors('notes');

        // Kalab mencentang ADV1 dengan alasan penolakan PROG1 -> ADV1 disetujui, PROG1 ditolak
        $this->actingAs($this->kalab)->post(route('approvals.decideKalab', $booking), [
            'checklist_mode' => '1',
            'approved_details' => [$dAdv->getRouteKey()],
            'notes' => 'PROG1 dipakai praktikum pengganti.',
        ])->assertRedirect(route('approvals.index'));

        $this->assertSame(BookingStatus::APPROVED, $booking->fresh()->status);
        $this->assertSame(BookingDetailStatus::APPROVED, $dAdv->fresh()->status);
        $this->assertSame(BookingDetailStatus::REJECTED, $dProg->fresh()->status);

        Carbon::setTestNow();
    }

    public function test_inactive_course_keeps_old_schedules_and_is_skipped_during_import(): void
    {
        $oldPeriod = Period::create([
            'name' => '2025/2026 Genap',
            'start_date' => '2026-02-09',
            'end_date' => '2026-06-26',
            'uts_start' => '2026-04-06',
            'uts_end' => '2026-04-17',
            'uas_start' => '2026-06-15',
            'uas_end' => '2026-06-26',
            'is_active' => false,
        ]);

        $inactiveCourse = Course::create([
            'id' => 'IN999',
            'study_program_id' => '72',
            'name' => 'Mata Kuliah Lama',
            'is_active' => true,
        ]);

        $historicalSchedule = Schedule::create([
            'period_id' => $oldPeriod->id,
            'course_id' => $inactiveCourse->id,
            'class_code' => 'A',
            'type' => ScheduleType::THEORY,
            'day_of_week' => 1,
            'user_id' => $this->dosen->id,
            'room_id' => $this->adv1->id,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ]);

        // Nonaktifkan mata kuliah -> jadwal periode lama tetap aman (tidak ikut terhapus)
        $this->actingAs($this->admin)->post(route('master.toggle', ['courses', 'IN999']))->assertRedirect();
        $this->assertFalse($inactiveCourse->fresh()->is_active);
        $this->assertDatabaseHas('schedule', ['id' => $historicalSchedule->id, 'course_id' => 'IN999']);

        // Import CSV yang memuat IN999 (nonaktif) + IN888 (aktif/baru)
        $csvContent = implode("\n", [
            'SEMESTER,KODE MK,MATA KULIAH,NIK,DOSEN,KODE KELAS,HARI,JAM AWAL,JAM AKHIR,RUANG',
            '1,IN999,Mata Kuliah Lama,720140,"Dosen TI",A,Senin,08.00,10.00,Lab ADV 1',
            '1,IN888,Mata Kuliah Aktif Baru,720140,"Dosen TI",A,Selasa,08.00,10.00,Lab Prog 1',
        ]);
        $file = UploadedFile::fake()->createWithContent('jadwal.csv', $csvContent);

        $this->actingAs($this->admin)->post(route('admin.schedules.import.store'), [
            'period_id' => $this->period->id,
            'file' => $file,
        ])->assertRedirect(route('admin.schedules.import'))
          ->assertSessionHas('success');

        // IN999 tetap nonaktif dan tidak masuk ke jadwal periode aktif, sedangkan IN888 berhasil masuk
        $this->assertFalse($inactiveCourse->fresh()->is_active);
        $this->assertDatabaseMissing('schedule', [
            'period_id' => $this->period->id,
            'course_id' => 'IN999',
        ]);
        $this->assertDatabaseHas('schedule', [
            'period_id' => $this->period->id,
            'course_id' => 'IN888',
        ]);
    }

    public function test_unverified_visitor_expires_after_24h_auto_deleted_and_can_reregister(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00'));

        $this->post('/register', [
            'name' => 'Calon Visitor 24 Jam',
            'pic_or_instansi' => 'Komunitas Linux',
            'phone' => '08123456789',
            'email' => 'linux@rev.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $pendingUser = TemporaryUser::where('email', 'linux@rev.test')->firstOrFail();
        $this->assertDatabaseMissing('user', ['email' => 'linux@rev.test']);

        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(1440),
            ['id' => $pendingUser->verificationRouteId(), 'hash' => sha1($pendingUser->email)]
        );

        // Sebelum diverifikasi: tidak muncul di daftar visitor maupun badge pending
        $this->actingAs($this->staff)->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Calon Visitor 24 Jam');

        \Illuminate\Support\Facades\Auth::logout();

        // Lewat 25 jam -> link verifikasi ditolak & data temporary dihapus otomatis
        Carbon::setTestNow(Carbon::parse('2026-12-02 11:00:00'));

        $this->get($verifyUrl)
            ->assertRedirect(route('register'));
        $this->assertDatabaseMissing('temporary_user', ['email' => 'linux@rev.test']);
        $this->assertDatabaseMissing('user', ['email' => 'linux@rev.test']);

        // Bisa mendaftar ulang dengan email yang sama setelah sesi 24 jam habis
        $this->post('/register', [
            'name' => 'Calon Visitor Baru',
            'pic_or_instansi' => 'Komunitas Linux',
            'phone' => '08123456789',
            'email' => 'linux@rev.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));
        $this->assertDatabaseHas('temporary_user', ['email' => 'linux@rev.test', 'name' => 'Calon Visitor Baru']);

        // Pastikan command scheduler users:purge-unverified juga membersihkan tabel temporary_user
        DB::table('temporary_user')
            ->where('email', 'linux@rev.test')
            ->update(['created_at' => now()->subHours(25)->format('Y-m-d H:i:s.u')]);
        Artisan::call('users:purge-unverified');
        $this->assertDatabaseMissing('temporary_user', ['email' => 'linux@rev.test']);

        Carbon::setTestNow();
    }

    public function test_attachment_max_2mb_max_1_file_and_hashed_filename_via_store(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00'));

        $fileA = UploadedFile::fake()->create('surat_sama.pdf', 1024, 'application/pdf');
        $fileB = UploadedFile::fake()->create('surat_sama.pdf', 1024, 'application/pdf');

        // Dua user berbeda mengunggah berkas dengan nama identik -> keduanya tersimpan dengan path hash unik
        $this->actingAs($this->dosen)->post(route('bookings.store'), [
            'pic_name' => 'Dosen TI',
            'pic_phone' => '08123456789',
            'purpose' => 'Kegiatan 1',
            'slots' => [['room_id' => 'ADV1', 'date' => '2026-12-10', 'start' => '08:00', 'end' => '10:00']],
            'attachment' => $fileA,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor Aktif',
            'pic_phone' => '08123456789',
            'purpose' => 'Kegiatan 2',
            'slots' => [['room_id' => 'PROG1', 'date' => '2026-12-10', 'start' => '08:00', 'end' => '10:00']],
            'attachment' => $fileB,
        ])->assertSessionHasNoErrors();

        $att1 = Booking::where('purpose', 'Kegiatan 1')->firstOrFail()->attachments()->firstOrFail();
        $att2 = Booking::where('purpose', 'Kegiatan 2')->firstOrFail()->attachments()->firstOrFail();

        $this->assertSame('surat_sama.pdf', $att1->original_name);
        $this->assertSame('surat_sama.pdf', $att2->original_name);
        $this->assertNotSame($att1->stored_path, $att2->stored_path);
        Storage::disk('local')->assertExists($att1->path);
        Storage::disk('local')->assertExists($att2->path);

        // File > 2 MB (2500 KB) ditolak
        $tooBig = UploadedFile::fake()->create('terlalu_besar.pdf', 2500, 'application/pdf');
        $this->actingAs($this->dosen)->post(route('bookings.store'), [
            'pic_name' => 'Dosen TI',
            'pic_phone' => '08123456789',
            'purpose' => 'Kegiatan Gagal',
            'slots' => [['room_id' => 'ADV1', 'date' => '2026-12-11', 'start' => '08:00', 'end' => '10:00']],
            'attachment' => $tooBig,
        ])->assertSessionHasErrors('attachment');

        Carbon::setTestNow();
    }

    public function test_tabbed_user_and_visitor_page_respects_role_visibility(): void
    {
        // Admin & Kalab melihat kedua tab (Tab Pengguna + Tab Visitor)
        $this->actingAs($this->admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Tab Pengguna')
            ->assertSee('Tab Visitor')
            ->assertSee('id="usersTable"', false)
            ->assertSee('id="visitorApprovalsTable"', false);

        // Staf Lab dapat membuka halaman terpadu tetapi HANYA melihat Tab Visitor (tanpa Kelola Pengguna)
        $this->actingAs($this->staff)->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Tab Pengguna')
            ->assertDontSee('id="usersTable"', false)
            ->assertSee('id="visitorApprovalsTable"', false);
    }
}
