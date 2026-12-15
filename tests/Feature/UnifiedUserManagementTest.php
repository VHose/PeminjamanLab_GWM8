<?php

namespace Tests\Feature;

use App\Models\Period;
use App\Models\Role;
use App\Models\TemporaryUser;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UnifiedUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kalab;
    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();

        $roleAdmin = Role::create(['name' => 'Admin']);
        $roleKalab = Role::create(['name' => 'Kepala_Lab']);
        Role::create(['name' => 'Visitor']);

        $this->period = Period::create([
            'name' => 'Ganjil 2026/2027',
            'start_date' => '2026-09-14',
            'end_date' => '2027-01-29',
            'uts_start' => '2026-11-02',
            'uts_end' => '2026-11-14',
            'uas_start' => '2027-01-18',
            'uas_end' => '2027-01-29',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'id' => 'ADM001',
            'name' => 'Admin Test',
            'email' => 'adm@test.com',
            'password' => bcrypt('password123'),
        ]);
        UserRole::create(['user_id' => $this->admin->id, 'role_id' => $roleAdmin->id, 'period_id' => $this->period->id]);

        $this->kalab = User::create([
            'id' => 'KLB001',
            'name' => 'Kalab Test',
            'email' => 'kalab@test.com',
            'password' => bcrypt('password123'),
        ]);
        UserRole::create(['user_id' => $this->kalab->id, 'role_id' => $roleKalab->id, 'period_id' => $this->period->id]);
    }

    public function test_both_admin_and_kalab_can_access_unified_user_management(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($this->kalab)->get(route('admin.users.index'))->assertOk();
    }

    public function test_newly_registered_user_is_hidden_until_verified_and_purged_after_24_hours(): void
    {
        // Register a new visitor (belum verifikasi email)
        $this->post('/register', [
            'name' => 'Mahasiswa Baru',
            'email' => 'maba@maranatha.ac.id',
            'phone' => '0811223344',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'));

        $newTempVisitor = TemporaryUser::where('email', 'maba@maranatha.ac.id')->first();
        $this->assertNotNull($newTempVisitor);
        $this->assertDatabaseMissing('user', ['email' => 'maba@maranatha.ac.id']);

        // Sebelum email diverifikasi, TIDAK boleh tampil di daftar Pengguna maupun Tab Visitor
        $this->actingAs($this->admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Mahasiswa Baru');
        $this->actingAs($this->kalab)->get(route('admin.users.index', ['tab' => 'visitors']))
            ->assertOk()
            ->assertDontSee('Mahasiswa Baru');

        // Setelah klik link verifikasi (< 24 jam), data dipindahkan ke tabel master user & muncul di Tab Visitor
        \Illuminate\Support\Facades\Auth::logout();
        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(1440),
            ['id' => $newTempVisitor->verificationRouteId(), 'hash' => sha1($newTempVisitor->email)]
        );
        $this->get($verifyUrl)->assertRedirect(route('login'));

        $this->assertDatabaseMissing('temporary_user', ['email' => 'maba@maranatha.ac.id']);
        $this->assertDatabaseHas('user', ['email' => 'maba@maranatha.ac.id', 'status' => 'pending']);

        $this->actingAs($this->admin)->get(route('admin.users.index', ['tab' => 'visitors']))
            ->assertOk()
            ->assertSee('Mahasiswa Baru');

        $this->actingAs($this->kalab)->get(route('admin.users.index', ['tab' => 'visitors']))
            ->assertOk()
            ->assertSee('Mahasiswa Baru');

        // Data temporary yang sudah melewati 24 jam otomatis terhapus saat halaman dibuka
        TemporaryUser::create([
            'created_at' => now()->subHours(25)->format('Y-m-d H:i:s.u'),
            'name' => 'Visitor Kedaluwarsa',
            'pic_or_instansi' => 'Umum / Eksternal',
            'email' => 'expired@maranatha.ac.id',
            'password' => bcrypt('password123'),
            'ip_address' => '10.0.0.99',
        ]);

        $this->actingAs($this->admin)->get(route('admin.users.index', ['tab' => 'visitors']))
            ->assertOk()
            ->assertDontSee('Visitor Kedaluwarsa');
        $this->assertDatabaseMissing('temporary_user', ['email' => 'expired@maranatha.ac.id']);
        $this->assertDatabaseMissing('user', ['email' => 'expired@maranatha.ac.id']);
    }
}
