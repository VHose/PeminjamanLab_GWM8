<?php

namespace Tests\Concerns;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\Period;
use App\Models\Role;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserRole;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;

trait CreatesLabFixtures
{
    /**
     * Memastikan 6 peran standar aplikasi tersedia di tabel `role`.
     *
     * @return array<string, Role>
     */
    protected function seedCoreRoles(): array
    {
        $roles = [];
        foreach (['Visitor', 'Staf_Lab', 'Dosen', 'Kepala_Prodi', 'Kepala_Lab', 'Admin'] as $name) {
            $roles[$name] = Role::firstOrCreate(['name' => $name]);
        }

        return $roles;
    }

    protected function createStudyProgram(string $id = '72', array $overrides = []): StudyProgram
    {
        return StudyProgram::firstOrCreate(
            ['id' => $id],
            array_merge([
                'name' => 'Teknik Informatika',
                'color_hex' => '#FFF3B0',
                'is_active' => true,
            ], $overrides)
        );
    }

    protected function createActivePeriod(array $overrides = []): Period
    {
        return Period::create(array_merge([
            'name' => '2026/2027 Ganjil',
            'start_date' => '2026-09-14',
            'end_date' => '2027-01-29',
            'uts_start' => '2026-11-02',
            'uts_end' => '2026-11-13',
            'uas_start' => '2027-01-18',
            'uas_end' => '2027-01-29',
            'is_active' => true,
        ], $overrides));
    }

    protected function createRoom(string $id = 'PROG1', int $capacity = 40, array $overrides = []): Room
    {
        return Room::firstOrCreate(
            ['id' => $id],
            array_merge([
                'name' => "Lab {$id}",
                'capacity' => $capacity,
                'is_active' => true,
            ], $overrides)
        );
    }

    protected function createUserWithRole(
        string $roleName,
        array $userOverrides = [],
        ?string $startDate = null,
        ?string $endDate = null
    ): User {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $unique = strtolower($roleName) . '_' . substr(md5(uniqid((string) mt_rand(), true)), 0, 8);

        $user = User::create(array_merge([
            'id' => strtoupper(substr($unique, 0, 12)),
            'name' => "User {$roleName}",
            'email' => "{$unique}@example.com",
            'phone' => '081234567890',
            'password' => Hash::make('password123'),
            'status' => 'active',
            'is_active' => true,
            'email_verified_at' => now(),
        ], $userOverrides));

        UserRole::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        User::flushRoleCache();

        return $user->fresh('roles');
    }

    protected function createVisitor(
        string $status = 'active',
        bool $isActive = true,
        bool $verified = true,
        array $overrides = []
    ): User {
        return $this->createUserWithRole('Visitor', array_merge([
            'name' => 'Mahasiswa Peminjam',
            'status' => $status,
            'is_active' => $isActive,
            'email_verified_at' => $verified ? now() : null,
        ], $overrides));
    }

    /**
     * Mengembalikan tanggal kerja masa depan (YYYY-MM-DD) yang bukan hari Minggu.
     */
    protected function nextWorkingDate(int $minDaysAhead = 4, ?int $targetIsoDay = null): string
    {
        $date = now()->copy()->addDays($minDaysAhead)->startOfDay();

        while (true) {
            if ($targetIsoDay !== null) {
                if ($date->dayOfWeekIso === $targetIsoDay) {
                    break;
                }
            } elseif (! $date->isSunday()) {
                break;
            }
            $date->addDay();
        }

        return $date->toDateString();
    }

    protected function createBookingWithDetail(
        User $owner,
        Room $room,
        string $date,
        string $start = '13:00:00',
        string $end = '15:00:00',
        BookingStatus $status = BookingStatus::PENDING_KAPRODI,
        BookingDetailStatus $detailStatus = BookingDetailStatus::PENDING,
        array $overrides = []
    ): Booking {
        $booking = Booking::create(array_merge([
            'user_id' => $owner->id,
            'pic_name' => $owner->name,
            'pic_phone' => $owner->phone ?? '081234567890',
            'purpose' => 'Kegiatan Praktikum Terjadwal',
            'status' => $status,
            'decision_note' => null,
        ], $overrides));

        BookingDetail::create([
            'booking_id' => $booking->id,
            'room_id' => $room->id,
            'booking_date' => $date,
            'start_time' => strlen($start) === 5 ? "{$start}:00" : $start,
            'end_time' => strlen($end) === 5 ? "{$end}:00" : $end,
            'status' => $detailStatus,
        ]);

        return $booking->fresh('details.room');
    }
}
