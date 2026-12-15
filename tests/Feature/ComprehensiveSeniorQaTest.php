<?php

namespace Tests\Feature;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\Course;
use App\Models\Period;
use App\Models\PeriodHoliday;
use App\Models\Role;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\TemporaryUser;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ComprehensiveSeniorQaTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;
    private StudyProgram $prodiIf;
    private StudyProgram $prodiSi;
    private Room $roomAdv1;
    private Room $roomProg1;

    private Role $roleAdmin;
    private Role $roleKalab;
    private Role $roleKaprodi;
    private Role $roleStaff;
    private Role $roleDosen;
    private Role $roleVisitor;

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
        $this->prodiIf = StudyProgram::create([
            'id' => '72',
            'name' => 'S1 Teknik Informatika',
            'color_hex' => '#FFF3B0',
            'is_active' => true,
        ]);
        $this->prodiSi = StudyProgram::create([
            'id' => '73',
            'name' => 'S1 Sistem Informasi',
            'color_hex' => '#D8F3DC',
            'is_active' => true,
        ]);

        $this->period = Period::create([
            'name' => '2026/2027 Ganjil',
            'start_date' => '2026-09-14', // Monday
            'end_date' => '2027-01-29',
            'uts_start' => '2026-11-02',
            'uts_end' => '2026-11-13',
            'uas_start' => '2027-01-18',
            'uas_end' => '2027-01-29',
            'is_active' => true,
        ]);

        $this->roomAdv1 = Room::create([
            'id' => 'ADV1',
            'name' => 'Lab Advance 1',
            'capacity' => 40,
            'is_active' => true,
        ]);
        $this->roomProg1 = Room::create([
            'id' => 'PROG1',
            'name' => 'Lab Programming 1',
            'capacity' => 45,
            'is_active' => true,
        ]);

        $this->roleAdmin = Role::create(['name' => 'Admin']);
        $this->roleKalab = Role::create(['name' => 'Kepala_Lab']);
        $this->roleKaprodi = Role::create(['name' => 'Kepala_Prodi']);
        $this->roleStaff = Role::create(['name' => 'Staf_Lab']);
        $this->roleDosen = Role::create(['name' => 'Dosen']);
        $this->roleVisitor = Role::create(['name' => 'Visitor']);

        $this->admin = $this->makeUser('ADM01', 'Admin Sistem', 'admin@qa.test', $this->roleAdmin);
        $this->kalab = $this->makeUser('KLB01', 'Kepala Lab QA', 'kalab@qa.test', $this->roleKalab, '72');
        $this->kaprodi = $this->makeUser('KPR01', 'Kaprodi QA', 'kaprodi@qa.test', $this->roleKaprodi, '72');
        $this->staff = $this->makeUser('STF01', 'Staf Lab QA', 'staff@qa.test', $this->roleStaff, '72');
        $this->dosen = $this->makeUser('DSN01', 'Dosen QA', 'dosen@qa.test', $this->roleDosen, '72');
        $this->visitor = $this->makeUser('V000001', 'Visitor Aktif QA', 'visitor@qa.test', $this->roleVisitor, '00', 'HIMA IF');
    }

    private function makeUser(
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
            'phone' => '081234567890',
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

    /**
     * Find the next Monday-Saturday date at least $minDaysFromNow days ahead.
     */
    private function nextValidBookingDate(int $minDaysFromNow = 3): string
    {
        $date = now()->addDays($minDaysFromNow)->startOfDay();
        if ($date->isSunday()) {
            $date->addDay();
        }

        return $date->toDateString();
    }

    /* =========================================================================
     * 1. LOGIN 2x2 DECISION TABLE + INPUT VALIDATION + LOGOUT
     * ========================================================================= */

    public function test_login_decision_table_all_four_credential_combinations_and_logout(): void
    {
        // Case 1: Email BENAR & Password SALAH -> Gagal login
        $respTrueFalse = $this->from('/login')->post('/login', [
            'email' => 'dosen@qa.test',
            'password' => 'wrong-password-999',
        ]);
        $respTrueFalse->assertRedirect('/login');
        $respTrueFalse->assertSessionHasErrors('email');
        $this->assertGuest();

        // Case 2: Email SALAH & Password BENAR -> Gagal login
        $respFalseTrue = $this->from('/login')->post('/login', [
            'email' => 'tidak-terdaftar@qa.test',
            'password' => 'password123',
        ]);
        $respFalseTrue->assertRedirect('/login');
        $respFalseTrue->assertSessionHasErrors('email');
        $this->assertGuest();

        // Case 3: Email SALAH & Password SALAH -> Gagal login
        $respFalseFalse = $this->from('/login')->post('/login', [
            'email' => 'tidak-terdaftar@qa.test',
            'password' => 'salah-juga-999',
        ]);
        $respFalseFalse->assertRedirect('/login');
        $respFalseFalse->assertSessionHasErrors('email');
        $this->assertGuest();

        // Validation: Email kosong / format salah & Password kosong
        $respInvalidFormat = $this->from('/login')->post('/login', [
            'email' => 'bukan-format-email',
            'password' => '',
        ]);
        $respInvalidFormat->assertRedirect('/login');
        $respInvalidFormat->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();

        // Case 4: Email BENAR & Password BENAR -> Berhasil login
        $respTrueTrue = $this->post('/login', [
            'email' => 'dosen@qa.test',
            'password' => 'password123',
        ]);
        $respTrueTrue->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->dosen);

        // Logout -> Sesi diakhiri kembali menjadi Guest
        $this->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();
    }

    /* =========================================================================
     * 2. REGISTRASI VISITOR & MATRIKS AKSES 4 KONDISI (VERIFIKASI x APPROVAL)
     * ========================================================================= */

    public function test_visitor_registration_combinatorial_validation_matrix(): void
    {
        // Invalid 1: Konfirmasi password tidak cocok
        $this->from('/register')->post('/register', [
            'name' => 'Calon Visitor',
            'pic_or_instansi' => 'BEM',
            'phone' => '08111222333',
            'email' => 'baru@qa.test',
            'password' => 'password123',
            'password_confirmation' => 'berbeda123',
        ])->assertSessionHasErrors('password');

        // Invalid 2: Password kurang dari 8 karakter
        $this->from('/register')->post('/register', [
            'name' => 'Calon Visitor',
            'pic_or_instansi' => 'BEM',
            'phone' => '08111222333',
            'email' => 'baru@qa.test',
            'password' => '12345',
            'password_confirmation' => '12345',
        ])->assertSessionHasErrors('password');

        // Invalid 3: Email duplikat (sudah dipakai user lain)
        $this->from('/register')->post('/register', [
            'name' => 'Duplikat Email',
            'pic_or_instansi' => 'BEM',
            'phone' => '08111222333',
            'email' => 'visitor@qa.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');

        // Invalid 4: Nama kosong & format email tidak valid
        $this->from('/register')->post('/register', [
            'name' => '',
            'email' => 'email-tanpa-domain',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors(['name', 'email']);

        // Valid: Semua input valid -> Tersimpan di tabel temporary_user dulu hingga link verifikasi diklik
        $respValid = $this->post('/register', [
            'name' => 'Visitor Valid Baru',
            'pic_or_instansi' => 'UKM Robotika',
            'phone' => '089988776655',
            'email' => 'robotika@qa.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
        $respValid->assertRedirect(route('verification.notice'));

        $tempCreated = TemporaryUser::where('email', 'robotika@qa.test')->firstOrFail();
        $this->assertDatabaseMissing('user', ['email' => 'robotika@qa.test']);

        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(1440),
            ['id' => $tempCreated->verificationRouteId(), 'hash' => sha1($tempCreated->email)]
        );
        $this->get($verifyUrl)->assertRedirect();

        $this->assertDatabaseMissing('temporary_user', ['email' => 'robotika@qa.test']);
        $created = User::where('email', 'robotika@qa.test')->firstOrFail();
        $this->assertSame('V000002', $created->id);
        $this->assertSame('pending', $created->status);
        $this->assertFalse($created->is_active);
    }

    public function test_visitor_booking_access_four_state_truth_table(): void
    {
        // State 1: Belum verifikasi email (hanya berada di temporary_user) -> percobaan login diarahkan ke verification.notice
        TemporaryUser::create([
            'created_at' => TemporaryUser::nextCreatedAt(),
            'name' => 'Matrix Temp Visitor',
            'pic_or_instansi' => 'Komunitas IT',
            'email' => 'matrix-unverified@qa.test',
            'password' => Hash::make('password123'),
            'ip_address' => '127.0.0.1',
        ]);
        $this->post('/login', [
            'email' => 'matrix-unverified@qa.test',
            'password' => 'password123',
        ])->assertRedirect(route('verification.notice'));
        $this->assertGuest();

        // State 2: Email SUDAH verifikasi & Akun PENDING -> Redirect ke bookings.index (warning)
        $v = User::create([
            'id' => 'V000099',
            'name' => 'Matrix Visitor',
            'pic_or_instansi' => 'Komunitas IT',
            'email' => 'matrix@qa.test',
            'password' => Hash::make('password123'),
            'status' => 'pending',
            'is_active' => false,
        ]);
        UserRole::create(['user_id' => $v->id, 'role_id' => $this->roleVisitor->id, 'start_date' => null, 'end_date' => null]);

        $this->actingAs($v->fresh())->get(route('bookings.create'))
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHas('warning');

        // State 3: Email SUDAH verifikasi & Akun DITOLAK (rejected) -> Redirect ke bookings.index (error)
        $this->actingAs($this->staff)->post(route('admin.visitor-approvals.reject', $v), [
            'reason' => 'Data belum lengkap',
        ])->assertRedirect();
        $this->actingAs($v->fresh())->get(route('bookings.create'))
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHas('error');

        // State 4: Email SUDAH verifikasi & Akun DISETUJUI (active) -> Diizinkan membuka form peminjaman (200 OK)
        $this->actingAs($this->kalab)->post(route('admin.visitor-approvals.approve', $v))
            ->assertRedirect();
        $this->actingAs($v->fresh())->get(route('bookings.create'))
            ->assertOk();
    }

    /* =========================================================================
     * 3. GANTI KATA SANDI (DECISION TABLE 4 KOMBINASI)
     * ========================================================================= */

    public function test_change_password_decision_table_combinations(): void
    {
        // Case 1: Password lama SALAH + Password baru valid -> Gagal
        $this->actingAs($this->dosen)->from(route('password.change'))
            ->post(route('password.change.update'), [
                'current_password' => 'salah-lama',
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])->assertSessionHasErrors('current_password');

        // Case 2: Password lama BENAR + Konfirmasi baru TIDAK COCOK -> Gagal
        $this->actingAs($this->dosen)->from(route('password.change'))
            ->post(route('password.change.update'), [
                'current_password' => 'password123',
                'password' => 'newpassword123',
                'password_confirmation' => 'beda999999',
            ])->assertSessionHasErrors('password');

        // Case 3: Password lama BENAR + Password baru TERLALU PENDEK (<8) -> Gagal
        $this->actingAs($this->dosen)->from(route('password.change'))
            ->post(route('password.change.update'), [
                'current_password' => 'password123',
                'password' => 'short',
                'password_confirmation' => 'short',
            ])->assertSessionHasErrors('password');

        // Case 4: Password lama BENAR + Password baru VALID & COCOK -> Berhasil
        $this->actingAs($this->dosen)
            ->post(route('password.change.update'), [
                'current_password' => 'password123',
                'password' => 'newsecurepass99',
                'password_confirmation' => 'newsecurepass99',
            ])->assertRedirect(route('home'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('newsecurepass99', $this->dosen->fresh()->password));
    }

    /* =========================================================================
     * 4. PENGAJUAN PEMINJAMAN: BOUNDARY VALUE ANALYSIS & KONFLIK JADWAL
     * ========================================================================= */

    public function test_booking_submission_boundary_values_and_conflict_matrix(): void
    {
        // BVA 1: Kurang dari H+2 (besok / H+1) -> Ditolak
        $tomorrow = now()->addDay();
        if ($tomorrow->isSunday()) {
            $tomorrow = now(); // hari ini (Sabtu) juga < H+2
        }
        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor QA',
            'pic_phone' => '08123456789',
            'purpose' => 'Uji H+1',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $tomorrow->toDateString(), 'start' => '08:00', 'end' => '10:00'],
            ],
        ])->assertSessionHasErrors('slots');

        // BVA 2: Hari Minggu (>= H+2) -> Ditolak
        $nextSunday = now()->addDays(2)->next(\Carbon\Carbon::SUNDAY)->toDateString();
        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor QA',
            'pic_phone' => '08123456789',
            'purpose' => 'Uji Hari Minggu',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $nextSunday, 'start' => '09:00', 'end' => '11:00'],
            ],
        ])->assertSessionHasErrors('slots');

        $validDate = $this->nextValidBookingDate(4);

        // BVA 3: Di luar jam operasional sebelum 07:00 (06:30 - 08:00) -> Ditolak
        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor QA',
            'pic_phone' => '08123456789',
            'purpose' => 'Uji Jam Pagi',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $validDate, 'start' => '06:30', 'end' => '08:00'],
            ],
        ])->assertSessionHasErrors('slots');

        // BVA 4: Di luar jam operasional setelah 22:00 (21:00 - 22:30) -> Ditolak
        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor QA',
            'pic_phone' => '08123456789',
            'purpose' => 'Uji Jam Malam',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $validDate, 'start' => '21:00', 'end' => '22:30'],
            ],
        ])->assertSessionHasErrors('slots');

        // BVA 5: Jam selesai <= jam mulai (10:00 - 09:00) -> Ditolak
        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor QA',
            'pic_phone' => '08123456789',
            'purpose' => 'Uji Jam Terbalik',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $validDate, 'start' => '10:00', 'end' => '09:00'],
            ],
        ])->assertSessionHasErrors('slots.0.end');

        // BVA 6: Ekstensi lampiran berbahaya (.exe) -> Ditolak
        $badFile = UploadedFile::fake()->create('malware.exe', 100, 'application/octet-stream');
        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor QA',
            'pic_phone' => '08123456789',
            'purpose' => 'Uji File Exe',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $validDate, 'start' => '08:00', 'end' => '10:00'],
            ],
            'attachments' => [$badFile],
        ])->assertSessionHasErrors('attachments.0');

        // Valid Boundary: Tepat jam buka (07:00 - 10:00) dengan lampiran PDF valid -> Berhasil!
        $pdfFile = UploadedFile::fake()->create('surat-izin.pdf', 200, 'application/pdf');
        $respOk = $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Visitor QA',
            'pic_phone' => '08123456789',
            'purpose' => 'Workshop Pagi',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $validDate, 'start' => '07:00', 'end' => '10:00'],
            ],
            'attachments' => [$pdfFile],
        ]);
        $booking = Booking::latest('id')->firstOrFail();
        $respOk->assertRedirect(route('bookings.show', $booking));
        $this->assertSame(BookingStatus::PENDING_KAPRODI, $booking->status);

        // Buat booking approved pada PROG1 (13:00 - 15:00) lalu uji penolakan konflik di slot beririsan (14:00 - 16:00)
        $approvedExisting = Booking::create([
            'user_id' => $this->staff->id,
            'pic_name' => 'Staf QA',
            'pic_phone' => '08123456789',
            'purpose' => 'Kegiatan Disetujui',
            'status' => BookingStatus::APPROVED,
        ]);
        $approvedExisting->details()->create([
            'room_id' => 'PROG1',
            'start_datetime' => "{$validDate} 13:00:00",
            'end_datetime' => "{$validDate} 15:00:00",
            'status' => BookingDetailStatus::APPROVED,
        ]);

        $this->actingAs($this->dosen)->post(route('bookings.store'), [
            'pic_name' => 'Dosen QA',
            'pic_phone' => '081299998888',
            'purpose' => 'Bentrok Jadwal',
            'slots' => [
                ['room_id' => 'PROG1', 'date' => $validDate, 'start' => '14:00', 'end' => '16:00'],
            ],
        ])->assertSessionHasErrors('slots');
    }

    /* =========================================================================
     * 5. ALUR PERSETUJUAN 2 TAHAP, RESCHEDULE, DAN PEMBATALAN
     * ========================================================================= */

    public function test_approval_reschedule_and_cancellation_decision_matrix(): void
    {
        $validDate = $this->nextValidBookingDate(5);

        $booking = Booking::create([
            'user_id' => $this->visitor->id,
            'pic_name' => 'Visitor QA',
            'pic_phone' => '081234567890',
            'purpose' => 'Pelatihan Multi Lab',
            'status' => BookingStatus::PENDING_KAPRODI,
        ]);
        $detailAdv = $booking->details()->create([
            'room_id' => 'ADV1',
            'start_datetime' => "{$validDate} 08:00:00",
            'end_datetime' => "{$validDate} 10:00:00",
            'status' => BookingDetailStatus::PENDING,
        ]);
        $detailProg = $booking->details()->create([
            'room_id' => 'PROG1',
            'start_datetime' => "{$validDate} 10:00:00",
            'end_datetime' => "{$validDate} 12:00:00",
            'status' => BookingDetailStatus::PENDING,
        ]);

        // Unauthorized role (Dosen) mencoba menyetujui tahap Kaprodi -> 403
        $this->actingAs($this->dosen)->post(route('approvals.decideKaprodi', $booking), [
            'status' => 'approved',
        ])->assertForbidden();

        // Kaprodi menolak TANPA alasan -> Gagal validasi notes
        $this->actingAs($this->kaprodi)->post(route('approvals.decideKaprodi', $booking), [
            'status' => 'rejected',
            'notes' => '',
        ])->assertSessionHasErrors('notes');

        // Kaprodi menyetujui semua ruangan via checklist -> Status naik ke PENDING_KALAB
        $this->actingAs($this->kaprodi)->post(route('approvals.decideKaprodi', $booking), [
            'status' => 'approved',
            'approved_details' => [$detailAdv->getRouteKey(), $detailProg->getRouteKey()],
        ])->assertRedirect();
        $this->assertSame(BookingStatus::PENDING_KALAB, $booking->fresh()->status);

        // Kalab menyetujui ADV1 dan menolak PROG1 (dengan alasan) via checklist -> Booking menjadi APPROVED parsial
        $this->actingAs($this->kalab)->post(route('approvals.decideKalab', $booking), [
            'status' => 'approved',
            'approved_details' => [$detailAdv->getRouteKey()],
            'notes' => 'Dipakai maintenance',
        ])->assertRedirect();
        $this->assertSame(BookingStatus::APPROVED, $booking->fresh()->status);

        // Non-owner mencoba membatalkan -> 403
        $this->actingAs($this->dosen)->post(route('bookings.cancel', $booking))->assertForbidden();

        // Owner mengajukan Reschedule (Ubah Jadwal) H-5 -> Booking lama tetap terkunci APPROVED, child booking dibuat PENDING_KALAB
        $newDate = $this->nextValidBookingDate(7);
        $this->actingAs($this->visitor)->put(route('bookings.update', $booking), [
            'notes' => 'Perubahan tanggal narasumber',
            'slots' => [
                ['room_id' => 'PROG1', 'date' => $newDate, 'start' => '13:00', 'end' => '15:00'],
            ],
        ])->assertRedirect();

        $booking->refresh();
        $this->assertSame(BookingStatus::APPROVED, $booking->status);
        $rescheduleBooking = $booking->activePendingReschedule();
        $this->assertNotNull($rescheduleBooking);
        $this->assertSame(BookingStatus::PENDING_KALAB, $rescheduleBooking->status);
        $this->assertCount(1, $rescheduleBooking->details);
        $rescheduleDetail = $rescheduleBooking->details()->firstOrFail();
        $this->assertSame('PROG1', $rescheduleDetail->room_id);
        $this->assertSame($newDate, $rescheduleDetail->booking_date->toDateString());

        $this->actingAs($this->kalab)->post(route('approvals.decideKalab', $rescheduleBooking), [
            'status' => 'approved',
            'approved_details' => [$rescheduleDetail->getRouteKey()],
        ])->assertRedirect();

        $this->assertSame(BookingStatus::APPROVED, $rescheduleBooking->fresh()->status);
        $this->assertSame(BookingStatus::CANCELLED, $booking->fresh()->status);

        // Owner membatalkan sebelum H-2 -> Berhasil CANCELLED
        $this->actingAs($this->visitor)->post(route('bookings.cancel', $rescheduleBooking))
            ->assertRedirect();
        $this->assertSame(BookingStatus::CANCELLED, $rescheduleBooking->fresh()->status);
    }

    /* =========================================================================
     * 6. MATRIKS OTORISASI RBAC LINTAS 6 PERAN
     * ========================================================================= */

    public function test_rbac_access_matrix_across_all_protected_modules(): void
    {
        $matrix = [
            // Route => [Admin, Kalab, Kaprodi, Staf, Dosen, Visitor]
            route('admin.periods.index')           => [200, 403, 403, 403, 403, 403],
            route('master.index', 'courses')       => [200, 403, 403, 403, 403, 403],
            route('admin.users.index')             => [200, 200, 403, 200, 403, 403],
            route('admin.schedules.import')        => [200, 200, 403, 403, 403, 403],
            route('sections.index')                => [200, 200, 200, 200, 403, 403],
            route('approvals.index')               => [403, 200, 200, 403, 403, 403],
            route('admin.visitor-approvals.index') => [200, 200, 403, 200, 403, 403],
            route('logs.index')                    => [200, 200, 200, 200, 403, 403],
            route('bookings.index')                => [200, 200, 200, 200, 200, 200],
        ];

        $actors = [
            $this->admin,
            $this->kalab,
            $this->kaprodi,
            $this->staff,
            $this->dosen,
            $this->visitor,
        ];

        foreach ($matrix as $url => $expectedCodes) {
            foreach ($actors as $idx => $actor) {
                $response = $this->actingAs($actor)->get($url);
                $this->assertSame(
                    $expectedCodes[$idx],
                    $response->getStatusCode(),
                    "RBAC mismatch pada URL {$url} untuk aktor {$actor->id}"
                );
            }
        }
    }

    /* =========================================================================
     * 7. MASTER DATA CRUD, VALIDASI BOUNDARY, DAN TOGGLE AKTIF/NONAKTIF
     * ========================================================================= */

    public function test_master_data_crud_validation_and_toggle_matrix(): void
    {
        // 1. Study Programs: hex invalid ditolak, duplikat ID ditolak, valid diterima
        $this->actingAs($this->admin)->post(route('master.store', 'study-programs'), [
            'id' => '79',
            'name' => 'Magister Ilmu Komputer',
            'color_hex' => 'BUKANHEX',
        ])->assertSessionHasErrors('color_hex');

        $this->actingAs($this->admin)->post(route('master.store', 'study-programs'), [
            'id' => '72', // sudah ada
            'name' => 'Prodi Duplikat',
            'color_hex' => '#AABBCC',
        ])->assertSessionHasErrors('id');

        $this->actingAs($this->admin)->post(route('master.store', 'study-programs'), [
            'id' => '79',
            'name' => 'S2 Ilmu Komputer',
            'color_hex' => '#CCE5FF',
            'is_active' => 1,
        ])->assertRedirect(route('master.index', 'study-programs'));
        $this->assertDatabaseHas('study_program', ['id' => '79', 'is_active' => true]);

        // 2. Rooms: kapasitas di luar batas (0 dan 250) ditolak, kapasitas valid (1..200) diterima
        $this->actingAs($this->admin)->post(route('master.store', 'rooms'), [
            'id' => 'MMD1',
            'name' => 'Lab Multimedia',
            'capacity' => 0,
        ])->assertSessionHasErrors('capacity');

        $this->actingAs($this->admin)->post(route('master.store', 'rooms'), [
            'id' => 'MMD1',
            'name' => 'Lab Multimedia',
            'capacity' => 250,
        ])->assertSessionHasErrors('capacity');

        $this->actingAs($this->admin)->post(route('master.store', 'rooms'), [
            'id' => 'MMD1',
            'name' => 'Lab Multimedia',
            'capacity' => 35,
            'is_active' => 1,
        ])->assertRedirect(route('master.index', 'rooms'));

        // 3. Courses: prodi tidak valid ditolak, valid diterima, update & toggle berfungsi
        $this->actingAs($this->admin)->post(route('master.store', 'courses'), [
            'id' => 'IF999',
            'study_program_id' => '99', // tidak ada
            'name' => 'Pengujian Perangkat Lunak',
        ])->assertSessionHasErrors('study_program_id');

        $this->actingAs($this->admin)->post(route('master.store', 'courses'), [
            'id' => 'IF999',
            'study_program_id' => '72',
            'name' => 'Pengujian Perangkat Lunak',
            'is_active' => 1,
        ])->assertRedirect(route('master.index', 'courses'));

        $this->actingAs($this->admin)->put(route('master.update', ['courses', 'IF999']), [
            'study_program_id' => '73',
            'name' => 'Software Quality Assurance',
            'is_active' => 1,
        ])->assertRedirect(route('master.index', 'courses'));
        $this->assertDatabaseHas('course', ['id' => 'IF999', 'study_program_id' => '73', 'name' => 'Software Quality Assurance']);

        $this->actingAs($this->admin)->post(route('master.toggle', ['courses', 'IF999']))->assertRedirect();
        $this->assertFalse(Course::findOrFail('IF999')->is_active);

        $this->actingAs($this->admin)->post(route('master.toggle', ['courses', 'IF999']))->assertRedirect();
        $this->assertTrue(Course::findOrFail('IF999')->is_active);
    }

    /* =========================================================================
     * 8. PERIODE SEMESTER, HARI LIBUR, DAN KELOLA PENGGUNA
     * ========================================================================= */

    public function test_period_and_holiday_validation_and_single_active_period_rule(): void
    {
        // Mulai hari Selasa (2027-02-02) -> Ditolak karena wajib Senin
        $this->actingAs($this->admin)->post(route('admin.periods.store'), [
            'name' => '2026/2027 Genap',
            'start_date' => '2027-02-02', // Tuesday
            'end_date' => '2027-06-18',
        ])->assertSessionHasErrors('start_date');

        // Mulai hari Senin (2027-02-01) & jadikan aktif -> Periode lama otomatis nonaktif
        $this->actingAs($this->admin)->post(route('admin.periods.store'), [
            'name' => '2026/2027 Genap',
            'start_date' => '2027-02-01', // Monday
            'end_date' => '2027-06-18',
            'uts_start' => '2027-03-22',
            'uts_end' => '2027-04-02',
            'uas_start' => '2027-06-07',
            'uas_end' => '2027-06-18',
            'is_active' => 1,
        ])->assertRedirect(route('admin.periods.index'));

        $newPeriod = Period::where('name', '2026/2027 Genap')->firstOrFail();
        $this->assertTrue($newPeriod->is_active);
        $this->assertFalse($this->period->fresh()->is_active);

        // Peran tidak terikat periode semester: Admin & Kalab tetap aktif otomatis pada periode baru
        $this->assertDatabaseHas('user_role', [
            'user_id' => $this->admin->id,
            'role_id' => $this->roleAdmin->id,
            'start_date' => null,
            'end_date' => null,
        ]);
        $this->assertTrue($this->admin->fresh()->hasActiveRole('Admin'));
        $this->assertTrue($this->kalab->fresh()->hasActiveRole('Kepala_Lab'));
        $this->actingAs($this->admin->fresh())->get(route('admin.periods.index'))->assertOk();

        // Tambah hari libur valid & uji penolakan hari libur yang tumpang tindih
        $this->actingAs($this->admin)->post(route('admin.holidays.store', $newPeriod), [
            'period_id' => $newPeriod->id,
            'start_date' => '2027-03-10',
            'end_date' => '2027-03-12',
            'note' => 'Libur Nyepi',
        ])->assertRedirect();
        $this->assertSame(1, PeriodHoliday::where('period_id', $newPeriod->id)->count());

        $this->actingAs($this->admin)->post(route('admin.holidays.store', $newPeriod), [
            'period_id' => $newPeriod->id,
            'start_date' => '2027-03-11',
            'end_date' => '2027-03-13',
            'note' => 'Bentrok Libur',
        ])->assertSessionHasErrors();
    }

    public function test_user_management_crud_reset_password_roles_and_self_deactivation_guard(): void
    {
        // Tambah pengguna baru: ID duplikat ditolak
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'id' => 'DSN01',
            'name' => 'Duplikat NIK',
            'email' => 'unik@qa.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('id');

        // Tambah pengguna baru valid
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'id' => 'DSN99',
            'study_program_id' => '72',
            'name' => 'Dosen Baru QA',
            'email' => 'dsn99@qa.test',
            'phone' => '081200990099',
            'role_id' => $this->roleDosen->id,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('admin.users.index'));

        $dsn99 = User::findOrFail('DSN99');

        // Reset password pengguna oleh non-Admin (Kalab) -> 403, oleh Admin konfirmasi salah -> error, konfirmasi cocok -> berhasil
        $this->actingAs($this->kalab)->post(route('admin.users.resetPassword', $dsn99), [
            'password' => 'resetpass88',
            'password_confirmation' => 'resetpass88',
        ])->assertForbidden();

        $this->actingAs($this->admin)->post(route('admin.users.resetPassword', $dsn99), [
            'password' => 'resetpass88',
            'password_confirmation' => 'salahketik88',
        ])->assertSessionHasErrors('password');

        $this->actingAs($this->admin)->post(route('admin.users.resetPassword', $dsn99), [
            'password' => 'resetpass88',
            'password_confirmation' => 'resetpass88',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('resetpass88', $dsn99->fresh()->password));

        // Guard: Admin TIDAK BOLEH menonaktifkan akunnya sendiri
        $this->actingAs($this->admin)->post(route('admin.users.toggle', $this->admin))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertTrue($this->admin->fresh()->is_active);

        // Menonaktifkan pengguna lain berhasil
        $this->actingAs($this->admin)->post(route('admin.users.toggle', $dsn99))->assertRedirect();
        $this->assertFalse($dsn99->fresh()->is_active);

        // Update peran multi-role berbasis tanggal masa jabatan
        $kaprodiStart = now()->subDay()->toDateString();
        $kaprodiEnd = now()->addMonths(6)->toDateString();

        $this->actingAs($this->kalab)->put(route('admin.user-roles.update-user', $dsn99), [
            'role_ids' => [$this->roleDosen->id, $this->roleKaprodi->id],
            'role_dates' => [
                $this->roleKaprodi->id => [
                    'start_date' => $kaprodiStart,
                    'end_date' => $kaprodiEnd,
                ],
            ],
        ])->assertRedirect();

        $assignedRoleIds = UserRole::where('user_id', $dsn99->id)
            ->pluck('role_id')
            ->all();
        $this->assertEqualsCanonicalizing([$this->roleDosen->id, $this->roleKaprodi->id], $assignedRoleIds);
        $kaprodiRow = UserRole::where('user_id', $dsn99->id)
            ->where('role_id', $this->roleKaprodi->id)
            ->firstOrFail();
        $this->assertSame($kaprodiStart, $kaprodiRow->start_date?->toDateString());
        $this->assertSame($kaprodiEnd, $kaprodiRow->end_date?->toDateString());
    }

    /* =========================================================================
     * 9. AVAILABILITY ENDPOINT & REGRESI SELURUH REVISI TAMPILAN UI
     * ========================================================================= */

    public function test_availability_endpoint_returns_unavailable_and_pending_ranges(): void
    {
        $date = $this->nextValidBookingDate(6);

        $approved = Booking::create([
            'user_id' => $this->dosen->id,
            'pic_name' => 'Dosen QA',
            'pic_phone' => '08123',
            'purpose' => 'Kuliah Tambahan',
            'status' => BookingStatus::APPROVED,
        ]);
        $approved->details()->create([
            'room_id' => 'ADV1',
            'start_datetime' => "{$date} 08:00:00",
            'end_datetime' => "{$date} 10:00:00",
            'status' => BookingDetailStatus::APPROVED,
        ]);

        $pending = Booking::create([
            'user_id' => $this->visitor->id,
            'pic_name' => 'Visitor QA',
            'pic_phone' => '08123',
            'purpose' => 'Rapat HIMA',
            'status' => BookingStatus::PENDING_KAPRODI,
        ]);
        $pending->details()->create([
            'room_id' => 'ADV1',
            'start_datetime' => "{$date} 13:00:00",
            'end_datetime' => "{$date} 15:00:00",
            'status' => BookingDetailStatus::PENDING,
        ]);

        // Tanpa parameter -> validasi gagal
        $this->getJson(route('availability'))->assertStatus(422);

        // Parameter valid -> JSON berisi slot unavailable dan pending
        $resp = $this->getJson(route('availability', ['room_id' => 'ADV1', 'date' => $date]));
        $resp->assertOk()
            ->assertJsonCount(1, 'unavailable')
            ->assertJsonCount(1, 'pending');
    }

    public function test_ui_revisions_are_applied_consistently_across_views(): void
    {
        // 1. Riwayat Peminjaman: tanpa footer, tanpa '-- Semua', tanpa kolom Tipe & tombol Filter
        $bookingsPage = $this->actingAs($this->admin)->get(route('bookings.index'));
        $bookingsPage->assertOk()
            ->assertSee('Semua Periode')
            ->assertSee('Semua Ruangan')
            ->assertSee('Semua Status')
            ->assertDontSee('-- Semua')
            ->assertDontSee('Gedung Widya Maranatha (GWM) Lantai 8')
            ->assertDontSee('>Filter</button>', false);

        // 2. Persetujuan Peminjaman: ada filter periode & ruangan sisi klien, tanpa kolom Status Booking & filter status
        $approvalsPage = $this->actingAs($this->kalab)->get(route('approvals.index'));
        $approvalsPage->assertOk()
            ->assertSee('id="approvalPeriodFilter"', false)
            ->assertSee('id="approvalRoomFilter"', false)
            ->assertDontSee('id="approvalStatusFilter"', false)
            ->assertDontSee('id="approvalSearchInput"', false);

        // 3. Persetujuan Akun Visitor (Tab Terpadu): tanpa 4 kartu ringkasan atas, infoFiltered kosong, tanpa kolom ID
        $visitorPage = $this->actingAs($this->kalab)->get(route('admin.visitor-approvals.index'));
        $visitorPage->assertOk()
            ->assertDontSee('Semua Visitor')
            ->assertSee('infoFiltered: ""', false)
            ->assertSee('searchable: false, targets: [1, 2, 3, 4, 5]', false);

        // 4. Kelola Pengguna: tanpa kalimat petunjuk centang peran di modal, memiliki Tab Pengguna & Tab Visitor
        $usersPage = $this->actingAs($this->admin)->get(route('admin.users.index'));
        $usersPage->assertOk()
            ->assertSee('Tab Pengguna')
            ->assertSee('Tab Visitor')
            ->assertDontSee('Centang peran yang dimiliki pengguna ini untuk periode')
            ->assertSee('targets: [1, 2, 3]', false);

        // 5. Master Data: tab terpadu Ruangan Lab, Mata Kuliah & Program Studi + single sidebar link
        $roomsPage = $this->actingAs($this->admin)->get(route('master.index', 'rooms'));
        $roomsPage->assertOk()
            ->assertSee('id="masterTabs"', false)
            ->assertSee('id="masterRoomsTable"', false)
            ->assertSee('id="masterCoursesTable"', false)
            ->assertSee('id="masterStudyProgramsTable"', false)
            ->assertDontSee('id="masterSubmenu"', false);

        $coursesPage = $this->actingAs($this->admin)->get(route('master.index', 'courses'));
        $coursesPage->assertOk()
            ->assertSee('id="courseProdiFilter"', false)
            ->assertSee('id="courseStatusFilter"', false)
            ->assertDontSee('Filter Prodi:');

        // 6. Periode Semester & Edit Periode: ordering: false, Libur (0) non-link, tanpa tombol Kembali & btn-outline-info
        $periodsPage = $this->actingAs($this->admin)->get(route('admin.periods.index'));
        $periodsPage->assertOk()
            ->assertSee('ordering: false', false)
            ->assertSee('<span>Libur (0)</span>', false);

        $periodEditPage = $this->actingAs($this->admin)->get(route('admin.periods.edit', $this->period));
        $periodEditPage->assertOk()
            ->assertDontSee('>Kembali</a>', false)
            ->assertDontSee('btn-outline-info', false);

        // 7. Import Jadwal & Registrasi: tanpa alert-info hijau/biru pastel dan tanpa <code> merah
        $importPage = $this->actingAs($this->admin)->get(route('admin.schedules.import'));
        $importPage->assertOk()
            ->assertDontSee('alert-info', false)
            ->assertDontSee('<code>', false);

        // Saat sudah login, halaman register me-redirect (guest middleware), dan saat guest tampil tanpa alert-info
        $this->get(route('register'))->assertRedirect();
        auth()->logout();

        $registerPage = $this->get(route('register'));
        $registerPage->assertOk()
            ->assertDontSee('alert-info', false);
    }

    public function test_sections_legacy_routes_work_without_sql_column_errors(): void
    {
        $course = Course::create([
            'id' => 'IF202',
            'study_program_id' => '72',
            'name' => 'Struktur Data',
            'is_active' => true,
        ]);

        // Index & Create tidak boleh error SQL 500 (is_active, id, user_role period_id) dan menu tampil di sidebar
        $this->actingAs($this->kalab)->get(route('sections.index'))
            ->assertOk()
            ->assertSee('Jadwal Kelas Reguler')
            ->assertSee('id="sectionPeriodFilter"', false)
            ->assertSee('id="sectionStatusFilter"', false)
            ->assertSee('id="sectionDayFilter"', false)
            ->assertSee('id="sectionRoomFilter"', false)
            ->assertDontSee('<th>Periode</th>', false)
            ->assertDontSee('Semua Periode')
            ->assertSee('targets: [0, 1, 3, 4, 5, 6, 7, 8]', false);
        $this->actingAs($this->dosen)->get(route('home'))
            ->assertOk()
            ->assertDontSee(route('sections.index'));
        $this->actingAs($this->kalab)->get(route('sections.create'))
            ->assertOk()
            ->assertSee('IF202')
            ->assertSee('Dosen QA');

        // Validasi negatif: hari Sabtu (6) ditolak
        $this->actingAs($this->kalab)->post(route('sections.store'), [
            'period_id' => $this->period->id,
            'course_id' => $course->id,
            'room_id' => 'ADV1',
            'user_id' => $this->dosen->id,
            'class_code' => 'A',
            'type' => 1,
            'day_of_week' => 6,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ])->assertSessionHasErrors('day_of_week');

        // Store valid -> Edit -> Update -> Destroy berhasil penuh
        $this->actingAs($this->kalab)->post(route('sections.store'), [
            'period_id' => $this->period->id,
            'course_id' => $course->id,
            'room_id' => 'ADV1',
            'user_id' => $this->dosen->id,
            'class_code' => 'A',
            'type' => 1,
            'day_of_week' => 2,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ])->assertRedirect(route('sections.index'));

        $section = \App\Models\Schedule::latest('id')->firstOrFail();

        $this->actingAs($this->kalab)->get(route('sections.index'))
            ->assertOk()
            ->assertSee('72')
            ->assertSee('IF202');

        $this->actingAs($this->kalab)->get(route('sections.edit', $section))
            ->assertOk()
            ->assertSee('Struktur Data');

        $this->actingAs($this->kalab)->put(route('sections.update', $section), [
            'period_id' => $this->period->id,
            'course_id' => $course->id,
            'room_id' => 'PROG1',
            'user_id' => $this->dosen->id,
            'class_code' => 'B',
            'type' => 0,
            'day_of_week' => 3,
            'start_time' => '10:00',
            'end_time' => '12:00',
        ])->assertRedirect(route('sections.index'));

        $this->assertDatabaseHas('schedule', [
            'id' => $section->id,
            'room_id' => 'PROG1',
            'class_code' => 'B',
        ]);

        // Jadwal aktif harus dinonaktifkan dulu sebelum boleh dihapus permanen
        $this->actingAs($this->kalab)->delete(route('sections.destroy', $section))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('schedule', ['id' => $section->id]);

        // Nonaktifkan memberi catatan "Kelas dinonaktifkan" pada jadwal & sesi
        $this->actingAs($this->kalab)->post(route('sections.toggle', $section))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertDatabaseHas('schedule', [
            'id' => $section->id,
            'notes' => \App\Models\Schedule::DEACTIVATED_NOTE,
        ]);

        // Setelah nonaktif, baru dapat dihapus permanen
        $this->actingAs($this->kalab)->delete(route('sections.destroy', $section))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('schedule', ['id' => $section->id]);
    }

    public function test_multi_room_same_date_and_start_time_booking_splits_cleanly_without_duplicate_pk(): void
    {
        $validDate = $this->nextValidBookingDate(8);
        $nextValidDate = $this->nextValidBookingDate(10);

        // 1. Negatif: Ruangan SAMA (ADV1 & ADV1) pada tanggal & jam beririsan ditolak validasi (bukan error 500)
        $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Panitia Lomba',
            'pic_phone' => '081234567890',
            'purpose' => 'Duplikat Ruangan Sama',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $validDate, 'start' => '07:00', 'end' => '11:00'],
                ['room_id' => 'ADV1', 'date' => $validDate, 'start' => '07:00', 'end' => '11:00'],
            ],
        ])->assertSessionHasErrors('slots');

        // 2. Positif A: 2 Ruangan pada tanggal & jam mulai yang SAMA digabung menjadi 1 transaksi Booking dengan 2 BookingDetail
        $doc = UploadedFile::fake()->create('surat-lomba.pdf', 150, 'application/pdf');
        $respSameTime = $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Panitia Lomba Serentak',
            'pic_phone' => '081234567890',
            'purpose' => 'Lomba Pemrograman Serentak 2 Lab',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $validDate, 'start' => '07:00', 'end' => '11:00'],
                ['room_id' => 'PROG1', 'date' => $validDate, 'start' => '07:00', 'end' => '11:00'],
            ],
            'attachment' => $doc,
        ]);

        $createdSameTime = Booking::where('purpose', 'Lomba Pemrograman Serentak 2 Lab')->orderBy('id')->get();
        $this->assertCount(1, $createdSameTime);
        $singleSameTime = $createdSameTime->first();
        $respSameTime->assertRedirect(route('bookings.show', $singleSameTime));
        $this->assertCount(2, $singleSameTime->details);
        $this->assertEqualsCanonicalizing(['ADV1', 'PROG1'], $singleSameTime->details->pluck('room_id')->all());

        $att = $singleSameTime->attachments->firstOrFail();
        $this->actingAs($this->visitor)
            ->get(route('bookings.attachments.show', [$singleSameTime, $att]))
            ->assertOk();

        // 3. Positif B: 2 Ruangan pada tanggal & jam BERBEDA dalam 1 form juga disimpan sebagai 1 transaksi Booking
        $respDiffTime = $this->actingAs($this->visitor)->post(route('bookings.store'), [
            'pic_name' => 'Panitia Rangkaian Acara',
            'pic_phone' => '081234567890',
            'purpose' => 'Rangkaian Kegiatan 2 Hari Berbeda',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $validDate, 'start' => '13:00', 'end' => '15:00'],
                ['room_id' => 'PROG1', 'date' => $nextValidDate, 'start' => '08:00', 'end' => '10:00'],
            ],
        ]);

        $createdDiffTime = Booking::where('purpose', 'Rangkaian Kegiatan 2 Hari Berbeda')->orderBy('id')->get();
        $this->assertCount(1, $createdDiffTime);
        $singleDiffTime = $createdDiffTime->first();
        $respDiffTime->assertRedirect(route('bookings.show', $singleDiffTime));
        $this->assertCount(2, $singleDiffTime->details);
        $this->assertEqualsCanonicalizing(['ADV1', 'PROG1'], $singleDiffTime->details->pluck('room_id')->all());
    }

    public function test_booking_and_approval_tables_omit_id_and_approval_status_columns(): void
    {
        $b1 = Booking::create([
            'user_id' => $this->visitor->id,
            'pic_name' => 'Pemohon Tanpa Kolom ID',
            'pic_phone' => '081234567890',
            'purpose' => 'Tes UI Ringkas Tanpa Kolom ID',
            'status' => BookingStatus::PENDING_KAPRODI,
        ]);

        $bookingsResp = $this->actingAs($this->admin)->get(route('bookings.index'));
        $bookingsResp->assertOk()
            ->assertSee('Pemohon Tanpa Kolom ID')
            ->assertDontSee('>#' . $b1->id . '<', false)
            ->assertDontSee('<th class="text-start" style="width: 70px;">ID</th>', false);

        $approvalsResp = $this->actingAs($this->kaprodi)->get(route('approvals.index'));
        $approvalsResp->assertOk()
            ->assertSee('Pemohon Tanpa Kolom ID')
            ->assertDontSee('>#' . $b1->id . '<', false)
            ->assertDontSee('<th class="text-start">ID</th>', false)
            ->assertDontSee('<th class="text-start">Status Booking</th>', false)
            ->assertSee('Detail & Proses', false);
    }

    public function test_approved_booking_on_schedule_grid_shows_only_requester_and_time_without_purpose(): void
    {
        // Senin minggu ke-1 periode 2026/2027 Ganjil = 2026-09-14
        $approvedBooking = Booking::create([
            'user_id' => $this->visitor->id,
            'pic_name' => 'Valentino Hose (Mahasiswa)',
            'pic_phone' => '081234567890',
            'purpose' => 'Tujuan Rahasia Tidak Tampil Di Grid',
            'status' => BookingStatus::APPROVED,
        ]);
        BookingDetail::create([
            'booking_id' => $approvedBooking->id,
            'room_id' => 'ADV1',
            'booking_date' => '2026-09-14',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'status' => BookingDetailStatus::APPROVED,
        ]);

        // Role internal melihat nama peminjam dan jam saja (tanpa tujuan kegiatan)
        $internalResp = $this->actingAs($this->admin)->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 1,
            'day' => 1,
        ]));
        $internalResp->assertOk()
            ->assertSee('Valentino Hose (Mahasiswa)')
            ->assertSee('08:00 - 10:00')
            ->assertDontSee('Tujuan Rahasia Tidak Tampil Di Grid');

        // Tamu / Visitor melihat 'Peminjaman oleh v.h' tanpa karakter kurung '(' dan tanpa tujuan kegiatan
        $this->post('/logout');
        $publicResp = $this->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 1,
            'day' => 1,
        ]));
        $publicResp->assertOk()
            ->assertSee('Peminjaman oleh v.h')
            ->assertDontSee('v.h.(')
            ->assertSee('08:00 - 10:00')
            ->assertDontSee('Tujuan Rahasia Tidak Tampil Di Grid');
    }

    public function test_schedule_import_and_grid_distinguish_teori_vs_praktikum_labels_accurately(): void
    {
        $csvContent = implode("\n", [
            'SEMESTER,KODE MK,MATA KULIAH,NIK,DOSEN,KODE KELAS,HARI,JAM AWAL,JAM AKHIR,RUANG',
            '1,IN299,Dasar Pemrograman Lanjut (Teori),720140,"Prof. Dr. Ir. Mewati Ayub, M.T.",A,Senin,07.00,08.40,Lab ADV 1',
            '1,IN299,Dasar Pemrograman Lanjut (Praktikum),720140,"Prof. Dr. Ir. Mewati Ayub, M.T.",A,Selasa,09.30,11.30,Lab ADV 1',
            '1,IN231,Teknologi Multimedia,720247,"Erico Darmawan Handoyo, S.Kom., M.T.",A,Senin,13.00,14.40,Lab Prog 1',
        ]);

        $csvFile = UploadedFile::fake()->createWithContent('jadwal_import_uji.csv', $csvContent);

        $this->actingAs($this->admin)->post(route('admin.schedules.import.store'), [
            'period_id' => $this->period->id,
            'file' => $csvFile,
        ])->assertRedirect(route('admin.schedules.import'))
          ->assertSessionHas('success');

        // Master course IN299 menyimpan nama bersih tanpa tertimpa '(Praktikum)'
        $this->assertSame('Dasar Pemrograman Lanjut', Course::findOrFail('IN299')->name);
        $this->assertSame('Teknologi Multimedia', Course::findOrFail('IN231')->name);

        // Senin (day=1): harus tampil 'Dasar Pemrograman Lanjut (Teori)' & 'Teknologi Multimedia', BUKAN '(Praktikum)'
        $mondayResp = $this->actingAs($this->admin)->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 1,
            'day' => 1,
        ]));
        $mondayResp->assertOk()
            ->assertSee('Dasar Pemrograman Lanjut (Teori)')
            ->assertDontSee('Dasar Pemrograman Lanjut (Praktikum)')
            ->assertSee('Teknologi Multimedia')
            ->assertDontSee('Teknologi Multimedia (Teori)');

        // Selasa (day=2): harus tampil 'Dasar Pemrograman Lanjut (Praktikum)'
        $tuesdayResp = $this->actingAs($this->admin)->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 1,
            'day' => 2,
        ]));
        $tuesdayResp->assertOk()
            ->assertSee('Dasar Pemrograman Lanjut (Praktikum)');

        // Kasus data lama di DB yang sudah terlanjur menyimpan '(Praktikum)' pada course.name untuk jadwal type=0 (Teori)
        $legacyCourse = Course::create([
            'id' => 'IN063',
            'study_program_id' => '72',
            'name' => 'Grafika Komputer (Praktikum) (Gabung IN253 (P) kelas A)',
            'is_active' => true,
        ]);
        $legacyTheorySched = \App\Models\Schedule::create([
            'period_id' => $this->period->id,
            'course_id' => $legacyCourse->id,
            'class_code' => 'A',
            'type' => \App\Enums\ScheduleType::THEORY,
            'day_of_week' => 3,
            'user_id' => $this->dosen->id,
            'room_id' => 'ADV1',
            'start_time' => '07:00:00',
            'end_time' => '08:40:00',
        ]);
        $this->assertSame(
            'Grafika Komputer (Teori) (Gabung IN253 (T) kelas A)',
            $legacyTheorySched->displayCourseName(false)
        );

        // Halaman Jadwal Kelas Reguler (/sections) juga menampilkan (Teori) dan (Praktikum) dengan benar
        $sectionsResp = $this->actingAs($this->admin)->get(route('sections.index'));
        $sectionsResp->assertOk()
            ->assertSee('Dasar Pemrograman Lanjut (Teori)')
            ->assertSee('Dasar Pemrograman Lanjut (Praktikum)')
            ->assertSee('Grafika Komputer (Teori) (Gabung IN253 (T) kelas A)');
    }

    public function test_timezone_wib_no_back_button_on_booking_create_and_no_sunday_wording_on_grid(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        // Form pengajuan peminjaman ruangan tidak memiliki tombol Kembali
        $createResp = $this->actingAs($this->kaprodi)->get(route('bookings.create'));
        $createResp->assertOk()
            ->assertSee('Form Pengajuan Peminjaman Ruangan')
            ->assertDontSee('>Kembali</a>', false);

        // Pada hari Sabtu jam 16:25 WIB, Internal terblokir hingga jam sekarang (bukan jam 09:25 UTC) dan tanpa kata 'hari Minggu'
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-05 16:25:00', 'Asia/Jakarta'));

        $gridResp = $this->actingAs($this->kaprodi)->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 12,
            'day' => 6,
        ]));
        $gridResp->assertOk()
            ->assertSee('Tidak dapat dipinjam (waktu telah lewat)')
            ->assertDontSee('hari Minggu');

        preg_match('/JSON\.parse\(atob\("([^"]+)"\)\)/', $gridResp->getContent(), $matches);
        $payload = json_decode(base64_decode($matches[1]), true);
        $this->assertSame('2026-12-05 16:25', $payload['min_booking_datetime']);

        \Carbon\Carbon::setTestNow();
    }

    public function test_section_deactivate_first_workflow_period_filter_and_master_data_tabs(): void
    {
        $sp = \App\Models\StudyProgram::firstOrCreate(
            ['id' => 'IF'],
            ['name' => 'Teknik Informatika', 'is_active' => true]
        );
        $course = \App\Models\Course::firstOrCreate(
            ['id' => 'IF399'],
            ['name' => 'Pengujian Perangkat Lunak', 'study_program_id' => $sp->id, 'is_active' => true]
        );
        $courseId = $course->id;
        $roomId = 'ADV1';

        $this->actingAs($this->kalab)->post(route('sections.store'), [
            'period_id' => $this->period->id,
            'course_id' => $courseId,
            'user_id' => $this->dosen->id,
            'class_code' => 'Z',
            'type' => 0,
            'day_of_week' => 3,
            'room_id' => $roomId,
            'start_time' => '13:00',
            'end_time' => '15:00',
        ])->assertRedirect(route('sections.index'));

        $section = \App\Models\Schedule::where('period_id', $this->period->id)
            ->where('course_id', $courseId)
            ->where('class_code', 'Z')
            ->firstOrFail();

        $sessionsCount = \App\Models\ScheduleSession::where('schedule_id', $section->id)->count();
        $this->assertGreaterThan(0, $sessionsCount);

        // Tidak boleh langsung delete sebelum dinonaktifkan
        $this->actingAs($this->kalab)->delete(route('sections.destroy', $section))
            ->assertRedirect()
            ->assertSessionHas('error');

        // Nonaktifkan dari Jadwal Kelas Reguler -> note 'Kelas dinonaktifkan' pada jadwal & semua sesi
        $this->actingAs($this->kalab)->post(route('sections.toggle', $section))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('schedule', [
            'id' => $section->id,
            'notes' => \App\Models\Schedule::DEACTIVATED_NOTE,
        ]);

        $deactivatedCount = \App\Models\ScheduleSession::where('schedule_id', $section->id)
            ->where('is_active', false)
            ->where('note', \App\Models\Schedule::DEACTIVATED_NOTE)
            ->count();
        $this->assertSame($sessionsCount, $deactivatedCount);

        // Tampilan jadwal menampilkan note 'Kelas dinonaktifkan' dan /sections menampilkan tombol Hapus Permanen
        $firstSess = \App\Models\ScheduleSession::where('schedule_id', $section->id)->orderBy('session_date')->firstOrFail();
        $weekRow = collect($this->period->weekCalendar())->firstWhere('meeting_no', $firstSess->week_no);
        $this->actingAs($this->kalab)->get(route('home', [
            'period_id' => $this->period->id,
            'week' => $weekRow['week_index'],
            'day' => $firstSess->session_date->dayOfWeekIso,
        ]))->assertOk()->assertSee('Kelas dinonaktifkan');

        $sectionsResp = $this->actingAs($this->kalab)->get(route('sections.index'));
        $sectionsResp->assertOk()
            ->assertSee('title="Hapus Permanen"', false)
            ->assertSee('data-default="' . $this->period->id . '"', false)
            ->assertDontSee('<th>Periode</th>', false)
            ->assertDontSee('Semua Periode');

        // Aktifkan kembali memulihkan jadwal & sesi non-libur
        $this->actingAs($this->kalab)->post(route('sections.toggle', $section))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertDatabaseHas('schedule', [
            'id' => $section->id,
            'notes' => null,
        ]);
        $this->assertTrue($firstSess->fresh()->is_active);
        $this->assertNull($firstSess->fresh()->note);

        // Master Data: /master redirect ke rooms tab, /master/study-programs mengaktifkan tab Program Studi
        $this->actingAs($this->admin)->get(route('master.root'))
            ->assertRedirect(route('master.index', 'rooms'));

        $this->actingAs($this->admin)->get(route('master.index', 'study-programs'))
            ->assertOk()
            ->assertSee('id="masterTabs"', false)
            ->assertSee('tab-pane fade show active" id="pane-study-programs"', false);
    }

    public function test_sections_state_persistence_and_import_completion_notification_json(): void
    {
        // Halaman Jadwal Kelas Reguler menyimpan search, filter, & halaman di sessionStorage saat Ubah/Nonaktifkan
        $this->actingAs($this->kalab)->get(route('sections.index'))
            ->assertOk()
            ->assertSee('sections_ui_state_v1')
            ->assertSee('sections_restore_state_v1')
            ->assertSee('table.search(savedState.search)', false);

        // Halaman Import memuat banner notifikasi persisten & request Accept: application/json
        $this->actingAs($this->admin)->get(route('admin.schedules.import'))
            ->assertOk()
            ->assertSee('id="importResultAlert"', false)
            ->assertSee("'Accept', 'application/json'", false)
            ->assertSee('showAppToast(msg, \'success\', 0)', false);

        // Upload CSV via AJAX JSON mengembalikan respons 200 JSON lengkap (tidak tertelan redirect 302)
        $csvContent = implode("\n", [
            'SEMESTER,KODE MK,MATA KULIAH,NIK,DOSEN,KODE KELAS,HARI,JAM AWAL,JAM AKHIR,RUANG',
            '1,IN298,Struktur Data Lanjut,720140,"Dosen Uji Import",A,Senin,10.00,12.00,Lab ADV 1',
        ]);
        $csvFile = UploadedFile::fake()->createWithContent('import_notif.csv', $csvContent);

        $jsonResp = $this->actingAs($this->admin)->postJson(route('admin.schedules.import.store'), [
            'period_id' => $this->period->id,
            'file' => $csvFile,
        ]);

        $jsonResp->assertOk()
            ->assertJson([
                'status' => 'success',
                'period_name' => $this->period->name,
                'imported_count' => 1,
            ])
            ->assertJsonStructure(['status', 'message', 'period_name', 'imported_count', 'skipped_inactive', 'completed_at']);

        // Validasi gagal via JSON tetap mengembalikan 422 JSON dengan pesan error jelas
        $this->actingAs($this->admin)->postJson(route('admin.schedules.import.store'), [
            'period_id' => $this->period->id,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['file']);
    }

    public function test_master_delete_only_when_unused_and_period_toggle_preserves_admin_access(): void
    {
        // 1. Master Data: tab Ruangan tanpa kolom Keterangan; item belum terpakai bisa dihapus permanen
        $unusedRoom = Room::create(['id' => 'TST9', 'name' => 'Lab Unused 9', 'capacity' => 20, 'is_active' => true]);
        $unusedProdi = StudyProgram::create(['id' => '91', 'name' => 'Prodi Baru', 'color_hex' => '#EEEEEE', 'is_active' => true]);
        $usedProdi = StudyProgram::firstOrCreate(['id' => '72'], ['name' => 'Teknik Informatika', 'is_active' => true]);
        $unusedCourse = Course::create(['id' => 'TS101', 'study_program_id' => $usedProdi->id, 'name' => 'MK Baru', 'is_active' => true]);
        $usedCourse = Course::create(['id' => 'TS102', 'study_program_id' => $usedProdi->id, 'name' => 'MK Terpakai', 'is_active' => true]);

        \App\Models\Schedule::create([
            'period_id' => $this->period->id,
            'course_id' => $usedCourse->id,
            'class_code' => 'A',
            'type' => \App\Enums\ScheduleType::THEORY,
            'day_of_week' => 1,
            'user_id' => $this->dosen->id,
            'room_id' => 'ADV1',
            'start_time' => '07:00:00',
            'end_time' => '08:40:00',
        ]);

        $masterPage = $this->actingAs($this->admin)->get(route('master.index', 'rooms'));
        $masterPage->assertOk()
            ->assertDontSee('<th>Keterangan</th>', false)
            ->assertDontSee('<th>Warna</th>', false)
            ->assertSee('action="' . route('master.destroy', ['rooms', $unusedRoom->id]) . '"', false)
            ->assertDontSee('action="' . route('master.destroy', ['rooms', 'ADV1']) . '"', false)
            ->assertSee('action="' . route('master.destroy', ['courses', $unusedCourse->id]) . '"', false)
            ->assertDontSee('action="' . route('master.destroy', ['courses', $usedCourse->id]) . '"', false)
            ->assertSee('action="' . route('master.destroy', ['study-programs', $unusedProdi->id]) . '"', false)
            ->assertDontSee('action="' . route('master.destroy', ['study-programs', $usedProdi->id]) . '"', false);

        // Yang belum terpakai terhapus permanen dari DB
        $this->actingAs($this->admin)->delete(route('master.destroy', ['rooms', $unusedRoom->id]))
            ->assertRedirect(route('master.index', 'rooms'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('room', ['id' => $unusedRoom->id]);

        $this->actingAs($this->admin)->delete(route('master.destroy', ['courses', $unusedCourse->id]))
            ->assertRedirect(route('master.index', 'courses'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('course', ['id' => $unusedCourse->id]);

        $this->actingAs($this->admin)->delete(route('master.destroy', ['study-programs', $unusedProdi->id]))
            ->assertRedirect(route('master.index', 'study-programs'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('study_program', ['id' => $unusedProdi->id]);

        // Yang sudah terpakai ditolak saat DELETE langsung
        $this->actingAs($this->admin)->delete(route('master.destroy', ['rooms', 'ADV1']))
            ->assertRedirect(route('master.index', 'rooms'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('room', ['id' => 'ADV1']);

        $this->actingAs($this->admin)->delete(route('master.destroy', ['courses', $usedCourse->id]))
            ->assertRedirect(route('master.index', 'courses'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('course', ['id' => $usedCourse->id]);

        // 2. Periode Semester: tidak boleh menonaktifkan satu-satunya periode aktif
        $this->actingAs($this->admin)->delete(route('admin.periods.destroy', $this->period))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertTrue($this->period->fresh()->is_active);

        // Mengaktifkan periode baru tidak memutus jabatan struktural Admin/Kalab (jabatan terpisah dari periode)
        $otherPeriod = Period::create([
            'name' => '2026/2027 Pendek',
            'start_date' => '2027-07-05',
            'end_date' => '2027-08-27',
            'uts_start' => '2027-07-26',
            'uts_end' => '2027-07-30',
            'uas_start' => '2027-08-23',
            'uas_end' => '2027-08-27',
            'is_active' => false,
        ]);

        $this->actingAs($this->admin)->post(route('admin.periods.toggle', $otherPeriod))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($otherPeriod->fresh()->is_active);
        $this->assertDatabaseHas('user_role', [
            'user_id' => $this->admin->id,
            'role_id' => $this->roleAdmin->id,
        ]);
        $this->assertTrue($this->kalab->fresh()->hasActiveRole('Kepala_Lab'));

        // Akses Admin tetap aman dan halaman periode tetap bisa diakses (serta tombol Aktifkan tersedia pada periode nonaktif)
        $this->actingAs($this->admin->fresh())->get(route('admin.periods.index'))
            ->assertOk()
            ->assertSee('title="Aktifkan"', false);
    }

    public function test_booking_history_shows_per_room_status_and_staff_books_without_approval(): void
    {
        $this->assertSame('Diterima', BookingStatus::APPROVED->label());
        $this->assertSame('Ditolak', BookingStatus::REJECTED->label());
        $this->assertSame('Disetujui', BookingDetailStatus::APPROVED->label());
        $this->assertSame('Ditolak', BookingDetailStatus::REJECTED->label());

        $weekday = $this->nextValidBookingDate(4);
        $saturday = now()->addDays(2)->next(\Carbon\Carbon::SATURDAY)->toDateString();

        // 1. Staf_Lab meminjam langsung (termasuk hari Sabtu) tanpa perlu approval Kaprodi/Kalab
        $this->actingAs($this->staff)->post(route('bookings.store'), [
            'pic_name' => 'Staf Langsung',
            'pic_phone' => '081234567890',
            'purpose' => 'Maintenance Akhir Pekan',
            'slots' => [
                ['room_id' => 'ADV1', 'date' => $saturday, 'start' => '09:00', 'end' => '12:00'],
            ],
        ])->assertRedirect();

        $staffBooking = Booking::where('purpose', 'Maintenance Akhir Pekan')->firstOrFail();
        $this->assertSame(BookingStatus::APPROVED, $staffBooking->status);
        $this->assertSame(BookingDetailStatus::APPROVED, $staffBooking->details()->firstOrFail()->status);

        // Staf_Lab ubah jadwal (reschedule) langsung disetujui & mengganti slot di booking yang sama
        $newWeekday = $this->nextValidBookingDate(6);
        $this->actingAs($this->staff)->put(route('bookings.update', $staffBooking), [
            'notes' => 'Geser waktu maintenance',
            'slots' => [
                ['room_id' => 'PROG1', 'date' => $newWeekday, 'start' => '13:00', 'end' => '15:00'],
            ],
        ])->assertRedirect();

        $staffBooking->refresh();
        $this->assertSame(BookingStatus::APPROVED, $staffBooking->status);
        $this->assertSame('PROG1', $staffBooking->details()->firstOrFail()->room_id);
        $this->assertSame($newWeekday, $staffBooking->details()->firstOrFail()->booking_date->toDateString());

        // 2. Riwayat Peminjaman menampilkan status per baris ruangan (Diterima / Ditolak) tanpa label Selesai & tanpa background warna badge,
        //    sedangkan pada Detail header menampilkan Diterima Sebagian / Ditolak (bukan Selesai)
        $partialBooking = Booking::create([
            'user_id' => $this->visitor->id,
            'pic_name' => 'Visitor Parsial',
            'pic_phone' => '081234567899',
            'purpose' => 'Uji Status Ruangan Parsial',
            'status' => BookingStatus::APPROVED,
        ]);
        $partialBooking->details()->create([
            'room_id' => 'ADV1',
            'booking_date' => $weekday,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'status' => BookingDetailStatus::APPROVED,
        ]);
        $partialBooking->details()->create([
            'room_id' => 'PROG1',
            'booking_date' => $weekday,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'status' => BookingDetailStatus::REJECTED,
        ]);

        $rejectedBooking = Booking::create([
            'user_id' => $this->visitor->id,
            'pic_name' => 'Visitor Ditolak',
            'pic_phone' => '081234567888',
            'purpose' => 'Uji Status Ruangan Ditolak Semua',
            'status' => BookingStatus::REJECTED,
        ]);
        $rejectedBooking->details()->create([
            'room_id' => 'ADV1',
            'booking_date' => $weekday,
            'start_time' => '14:00:00',
            'end_time' => '16:00:00',
            'status' => BookingDetailStatus::REJECTED,
        ]);

        $indexResp = $this->actingAs($this->admin)->get(route('bookings.index'));
        $indexResp->assertOk()
            ->assertDontSee('value="done">Selesai</option>', false)
            ->assertSee('<option value="2">Diterima</option>', false)
            ->assertSee('<option value="3">Ditolak</option>', false)
            ->assertDontSee('<span class="badge text-bg-success">Selesai</span>', false)
            ->assertDontSee('<span class="badge text-bg-success">', false)
            ->assertDontSee('<span class="badge text-bg-danger">', false)
            ->assertSee('>Diterima</div>', false)
            ->assertSee('>Ditolak</div>', false);

        $detailResp = $this->actingAs($this->admin)->get(route('bookings.show', $partialBooking));
        $detailResp->assertOk()
            ->assertSee('Diterima Sebagian')
            ->assertDontSee('<span class="badge text-bg-success fs-6">Selesai</span>', false)
            ->assertSee('<span class="badge bg-success">Disetujui</span>', false)
            ->assertSee('<span class="badge bg-danger">Ditolak</span>', false);

        $rejectedDetailResp = $this->actingAs($this->admin)->get(route('bookings.show', $rejectedBooking));
        $rejectedDetailResp->assertOk()
            ->assertSee('<span class="badge text-bg-danger fs-6">Ditolak</span>', false)
            ->assertDontSee('>Selesai<', false);
    }
}
