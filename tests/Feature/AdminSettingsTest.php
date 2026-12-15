<?php

namespace Tests\Feature;

use App\Enums\ScheduleType;
use App\Enums\WeekType;
use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\Period;
use App\Models\PeriodHoliday;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\ScheduleSession;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserRole;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kalab;
    private User $visitor;
    private Period $period;
    private Role $adminRole;
    private Role $kalabRole;
    private Role $visitorRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::create(['name' => 'Admin']);
        $this->kalabRole = Role::create(['name' => 'Kepala_Lab']);
        Role::create(['name' => 'Staf_Lab']);
        Role::create(['name' => 'Dosen']);
        Role::create(['name' => 'Kepala_Prodi']);
        $this->visitorRole = Role::create(['name' => 'Visitor']);

        StudyProgram::create(['id' => '72', 'name' => 'Informatika', 'is_active' => true]);
        Room::create(['id' => 'ADV1', 'name' => 'Lab ADV 1', 'capacity' => 40, 'is_active' => true]);
        Room::create(['id' => 'DB', 'name' => 'Lab Database', 'capacity' => 40, 'is_active' => true]);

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

        $this->admin = User::create([
            'id' => 'ADMIN01',
            'name' => 'Admin Test',
            'email' => 'admin@test.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        UserRole::create([
            'user_id' => $this->admin->id,
            'role_id' => $this->adminRole->id,
            'period_id' => $this->period->id,
        ]);

        $this->kalab = User::create([
            'id' => 'KALAB01',
            'name' => 'Kalab Test',
            'email' => 'kalab@test.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        UserRole::create([
            'user_id' => $this->kalab->id,
            'role_id' => $this->kalabRole->id,
            'period_id' => $this->period->id,
        ]);

        $this->visitor = User::create([
            'id' => 'V000001',
            'name' => 'Visitor Test',
            'email' => 'visitor@test.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_non_admin_cannot_access_periods(): void
    {
        $this->actingAs($this->visitor)
            ->get(route('admin.periods.index'))
            ->assertStatus(403);

        $this->actingAs($this->kalab)
            ->get(route('admin.periods.index'))
            ->assertStatus(403);
    }

    public function test_admin_can_access_periods_page(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.periods.index'));

        $response->assertStatus(200);
        $response->assertSee('Periode Semester');
        $response->assertDontSee('Regenerate Sesi');

        $this->actingAs($this->admin)
            ->get(route('admin.holidays.index', $this->period))
            ->assertOk()
            ->assertDontSee('Sinkronkan ke Sesi Kuliah');
    }

    public function test_period_validation_must_be_monday_and_exam_ordering(): void
    {
        // 1. Coba buat periode dengan start_date hari Selasa (bukan Senin) -> gagal
        $this->actingAs($this->admin)
            ->post(route('admin.periods.store'), [
                'name' => '2027/2028 Ganjil',
                'start_date' => '2027-09-14', // Selasa
                'end_date' => '2028-01-28',
            ])
            ->assertSessionHasErrors(['start_date']);

        // 2. Coba buat periode dengan UAS sebelum UTS -> gagal
        $this->actingAs($this->admin)
            ->post(route('admin.periods.store'), [
                'name' => '2027/2028 Ganjil',
                'start_date' => '2027-09-13', // Senin
                'end_date' => '2028-01-28',
                'uts_start' => '2027-12-01',
                'uts_end' => '2027-12-10',
                'uas_start' => '2027-11-01', // UAS sebelum UTS!
                'uas_end' => '2027-11-10',
            ])
            ->assertSessionHasErrors(['uas_start']);

        // 3. Buat periode yang valid (Senin, UTS sebelum UAS, hanya 1 aktif)
        $this->actingAs($this->admin)
            ->post(route('admin.periods.store'), [
                'name' => '2026/2027 Genap',
                'start_date' => '2027-02-22', // Senin
                'end_date' => '2027-07-02',
                'uts_start' => '2027-04-12',
                'uts_end' => '2027-04-23',
                'uas_start' => '2027-06-21',
                'uas_end' => '2027-07-02',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.periods.index'));

        $newPeriod = Period::where('name', '2026/2027 Genap')->first();
        $this->assertNotNull($newPeriod);
        $this->assertTrue($newPeriod->is_active);
        // Periode lama harus dinonaktifkan otomatis
        $this->assertFalse($this->period->fresh()->is_active);
    }

    public function test_period_holiday_crud_and_overlap_validation(): void
    {
        // 1. Tambah hari libur valid
        $this->actingAs($this->admin)
            ->post(route('admin.holidays.store', $this->period), [
                'period_id' => $this->period->id,
                'start_date' => '2026-12-21',
                'end_date' => '2027-01-03',
                'note' => 'NATARU',
            ])
            ->assertSessionHas('success');

        $holiday = PeriodHoliday::where('period_id', $this->period->id)->where('note', 'NATARU')->first();
        $this->assertNotNull($holiday);
        $this->assertSame('2026-12-21', $holiday->start_date->toDateString());
        $this->assertSame('2027-01-03', $holiday->end_date->toDateString());

        // 2. Coba tambah libur yang tumpang tindih (overlap) -> harus ditolak
        $this->actingAs($this->admin)
            ->post(route('admin.holidays.store', $this->period), [
                'period_id' => $this->period->id,
                'start_date' => '2026-12-25',
                'end_date' => '2026-12-28',
                'note' => 'Libur Natal Bersama',
            ])
            ->assertSessionHasErrors(['start_date']);

        // 3. Hapus libur
        $this->actingAs($this->admin)
            ->delete(route('admin.holidays.destroy', [$this->period, '2026-12-21']))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('period_holiday', [
            'period_id' => $this->period->id,
            'start_date' => '2026-12-21',
        ]);
    }

    public function test_schedule_session_regeneration_does_not_overwrite_manual_edits(): void
    {
        $course = Course::create([
            'id' => 'INF001',
            'study_program_id' => '72',
            'name' => 'Logika Informatika',
            'is_active' => true,
        ]);

        $schedule = Schedule::create([
            'period_id' => $this->period->id,
            'course_id' => $course->id,
            'class_code' => 'A',
            'type' => ScheduleType::THEORY,
            'day_of_week' => 1, // Senin
            'user_id' => $this->admin->id,
            'room_id' => 'ADV1',
            'start_time' => '07:00:00',
            'end_time' => '08:40:00',
        ]);

        // 1. Trigger generate sesi internal (saat import / tambah kelas)
        $firstRun = $this->period->generateScheduleSessions();
        $this->assertGreaterThan(0, $firstRun['created']);

        $sessionW1 = ScheduleSession::where('schedule_id', $schedule->id)->where('week_no', 1)->first();
        $this->assertNotNull($sessionW1);
        $this->assertTrue($sessionW1->is_active);

        $sessionW2 = ScheduleSession::where('schedule_id', $schedule->id)->where('week_no', 2)->first();
        $this->assertNotNull($sessionW2);
        $this->assertTrue($sessionW2->is_active);

        // 2. Staf melakukan edit manual pada sesi pertemuan 1 (misal dinonaktifkan dan diberi catatan)
        $sessionW1->update([
            'is_active' => false,
            'note' => 'Dosen izin sakit, kelas ditiadakan',
            'room_id' => 'DB',
        ]);

        // 3. Generate ulang internal tidak menimpa perubahan manual
        $this->period->generateScheduleSessions();

        // Pastikan perubahan manual TIDAK tertimpa!
        $sessionW1Refreshed = ScheduleSession::where('schedule_id', $schedule->id)->where('week_no', 1)->first();
        $this->assertFalse($sessionW1Refreshed->is_active);
        $this->assertSame('Dosen izin sakit, kelas ditiadakan', $sessionW1Refreshed->note);
        $this->assertSame('DB', $sessionW1Refreshed->room_id);

        // 4. Tambah hari libur pada tanggal pertemuan 2 -> sesi W2 otomatis libur, manual W1 tidak berubah
        $w2Date = $sessionW2->session_date->toDateString();
        $this->actingAs($this->admin)
            ->post(route('admin.holidays.store', $this->period), [
                'period_id' => $this->period->id,
                'start_date' => $w2Date,
                'end_date' => $w2Date,
                'note' => 'Libur Dies Natalis',
            ])
            ->assertSessionHas('success');

        $sessionW2Holiday = ScheduleSession::where('schedule_id', $schedule->id)->where('week_no', 2)->first();
        $this->assertFalse($sessionW2Holiday->is_active);
        $this->assertSame('Libur Dies Natalis', $sessionW2Holiday->note);
        $this->assertSame('Dosen izin sakit, kelas ditiadakan', $sessionW1Refreshed->fresh()->note);

        // Pada kalender utama (/), hari libur tidak menampilkan jadwal kuliahnya sama sekali (bersih), hanya badge Libur
        $holidayGridResp = $this->actingAs($this->admin)->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 2,
            'day' => 1,
        ]));
        $holidayGridResp->assertOk()
            ->assertSee('Libur: Libur Dies Natalis')
            ->assertDontSee('Logika Informatika');

        // 5. Hapus hari libur tersebut -> sesi W2 otomatis aktif kembali dan muncul lagi di grid, W1 tetap nonaktif manual
        $this->actingAs($this->admin)
            ->delete(route('admin.holidays.destroy', [$this->period, $w2Date]))
            ->assertSessionHas('success');

        $sessionW2Restored = ScheduleSession::where('schedule_id', $schedule->id)->where('week_no', 2)->first();
        $this->assertTrue($sessionW2Restored->is_active);
        $this->assertNull($sessionW2Restored->note);
        $this->assertFalse($sessionW1Refreshed->fresh()->is_active);

        $this->actingAs($this->admin)->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 2,
            'day' => 1,
        ]))->assertOk()->assertSee('Logika Informatika');
    }

    public function test_user_can_change_password(): void
    {
        $seededUser = User::create([
            'id' => 'DOSEN01',
            'name' => 'Dosen Seeder',
            'email' => 'dosen01@test.com',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->actingAs($seededUser)
            ->get(route('password.change'))
            ->assertStatus(200);

        // User mengganti kata sandi
        $this->actingAs($seededUser)
            ->post(route('password.change.update'), [
                'current_password' => 'password123',
                'password' => 'sandiBaru2026!',
                'password_confirmation' => 'sandiBaru2026!',
            ])
            ->assertRedirect(route('home'));

        $this->assertTrue(Hash::check('sandiBaru2026!', $seededUser->fresh()->password));

        $this->actingAs($seededUser->fresh())
            ->get(route('home'))
            ->assertStatus(200);
    }

    public function test_kalab_can_extend_role_tenure_and_upload_staff(): void
    {
        $stafRole = Role::where('name', 'Staf_Lab')->first();
        $expiredStart = now()->subMonths(4)->toDateString();
        $expiredEnd = now()->subDay()->toDateString();
        $activeStart = now()->subDay()->toDateString();
        $activeEnd = now()->addMonths(6)->toDateString();

        // Di masa jabatan sebelumnya ada STF001 yang sudah berakhir kemarin
        $staffUser = User::create([
            'id' => 'STF001',
            'name' => 'Staf Lama',
            'email' => 'staf@test.com',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        $stafTenure = UserRole::create([
            'user_id' => $staffUser->id,
            'role_id' => $stafRole->id,
            'start_date' => $expiredStart,
            'end_date' => $expiredEnd,
        ]);

        $this->assertFalse($staffUser->hasActiveRole('Staf_Lab'));

        // Kepala Lab memperpanjang masa jabatan STF001 berdasarkan tanggal berjalan
        $this->actingAs($this->kalab)
            ->put(route('admin.user-roles.update', $stafTenure), [
                'start_date' => $activeStart,
                'end_date' => $activeEnd,
            ])
            ->assertSessionHas('success');

        $updatedTenure = $stafTenure->fresh();
        $this->assertSame($activeStart, $updatedTenure->start_date?->toDateString());
        $this->assertSame($activeEnd, $updatedTenure->end_date?->toDateString());
        $this->assertTrue($staffUser->fresh()->hasActiveRole('Staf_Lab'));

        // Unduh template CSV dan XLSX upload massal staf lab
        $this->actingAs($this->kalab)
            ->get(route('admin.user-roles.template', 'csv'))
            ->assertOk();
        $this->actingAs($this->kalab)
            ->get(route('admin.user-roles.template', 'xlsx'))
            ->assertOk();

        // Upload daftar staf teks dengan tanggal berlaku
        $this->actingAs($this->kalab)
            ->post(route('admin.user-roles.upload'), [
                'start_date' => $activeStart,
                'end_date' => $activeEnd,
                'staff_text' => "STF002, Asisten Baru, asisten@test.com, Staf_Lab\n720999, Dosen Baru, dosen99@test.com, Dosen, 72",
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('user', ['id' => 'STF002', 'email' => 'asisten@test.com']);
        $uploadedStafRole = UserRole::where('user_id', 'STF002')
            ->where('role_id', $stafRole->id)
            ->firstOrFail();
        $this->assertSame($activeStart, $uploadedStafRole->start_date?->toDateString());
        $this->assertSame($activeEnd, $uploadedStafRole->end_date?->toDateString());
        $this->assertDatabaseHas('user', ['id' => '720999', 'email' => 'dosen99@test.com']);
    }

    public function test_dashboard_week_selector_and_holiday_display(): void
    {
        PeriodHoliday::create([
            'period_id' => $this->period->id,
            'start_date' => '2026-12-21',
            'end_date' => '2027-01-03',
            'note' => 'NATARU (Natal dan Tahun Baru)',
        ]);

        $response = $this->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 1,
            'day' => 1, // Senin
        ]));

        $response->assertStatus(200);
        $response->assertSee('Minggu 1 (14 - 18 September 2026)');

        // Sabtu ada di tampilan
        $satResponse = $this->get(route('home', [
            'period_id' => $this->period->id,
            'week' => 1,
            'day' => 6, // Sabtu
        ]));
        $satResponse->assertStatus(200);
        $satResponse->assertSee('Sabtu');
    }
}
