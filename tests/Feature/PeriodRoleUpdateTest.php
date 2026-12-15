<?php

namespace Tests\Feature;

use App\Models\Period;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PeriodRoleUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_kalab_can_add_multiple_roles_to_user_in_period(): void
    {
        $period = Period::create([
            'name' => '2026/2027 Ganjil',
            'start_date' => '2026-09-14',
            'end_date' => '2027-01-29',
            'uts_start' => '2026-11-02',
            'uts_end' => '2026-11-13',
            'uas_start' => '2027-01-18',
            'uas_end' => '2027-01-29',
            'is_active' => true,
        ]);

        $kalabRole = Role::create(['name' => 'Kepala_Lab']);
        $dosenRole = Role::create(['name' => 'Dosen']);
        $kaprodiRole = Role::create(['name' => 'Kepala_Prodi']);

        $kalab = User::create([
            'id' => 'KLB001',
            'name' => 'Kalab Test',
            'email' => 'kalab@test.com',
            'password' => Hash::make('password'),
        ]);
        UserRole::create(['user_id' => $kalab->id, 'role_id' => $kalabRole->id, 'period_id' => $period->id]);

        $dosen = User::create([
            'id' => 'DSN001',
            'name' => 'Robby Tan',
            'email' => 'robby@test.com',
            'password' => Hash::make('password'),
        ]);
        UserRole::create(['user_id' => $dosen->id, 'role_id' => $dosenRole->id, 'period_id' => $period->id]);

        $this->assertTrue($dosen->hasRole('Dosen'));
        $this->assertFalse($dosen->hasRole('Kepala_Prodi'));

        $startDate = now()->subMonth()->toDateString();
        $endDate = now()->addMonths(6)->toDateString();

        $response = $this->actingAs($kalab)
            ->put(route('admin.user-roles.update-user', $dosen), [
                'role_ids' => [$dosenRole->id, $kaprodiRole->id],
                'role_dates' => [
                    $kaprodiRole->id => [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ],
                ],
            ]);

        $response->assertSessionHas('success');

        $this->assertDatabaseHas('user_role', [
            'user_id' => 'DSN001',
            'role_id' => $dosenRole->id,
        ]);

        $kaprodiRow = UserRole::where('user_id', 'DSN001')
            ->where('role_id', $kaprodiRole->id)
            ->firstOrFail();
        $this->assertSame($startDate, $kaprodiRow->start_date?->toDateString());
        $this->assertSame($endDate, $kaprodiRow->end_date?->toDateString());

        $dosen->refresh();
        $this->assertTrue($dosen->hasRole('Dosen'));
        $this->assertTrue($dosen->hasRole('Kepala_Prodi'));
    }
}
