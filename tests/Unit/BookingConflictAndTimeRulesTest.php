<?php

namespace Tests\Unit;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Enums\ScheduleType;
use App\Models\BookingDetail;
use App\Models\Course;
use App\Models\Schedule;
use App\Models\ScheduleSession;
use App\Models\User;
use App\Models\UserRole;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLabFixtures;
use Tests\TestCase;

class BookingConflictAndTimeRulesTest extends TestCase
{
    use CreatesLabFixtures;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_round_up_to_block_aligns_times_to_30_minute_boundaries(): void
    {
        $this->assertSame('09:00', BookingDetail::roundUpToBlock('09:00:00'));
        $this->assertSame('09:30', BookingDetail::roundUpToBlock('09:30'));
        $this->assertSame('11:30', BookingDetail::roundUpToBlock('11:10:00'));
        $this->assertSame('15:00', BookingDetail::roundUpToBlock('14:40'));
        $this->assertSame('17:30', BookingDetail::roundUpToBlock('17:01:00'));
    }

    public function test_slot_availability_rejects_sunday_and_detects_booking_overlaps(): void
    {
        $visitor = $this->createVisitor();
        $room = $this->createRoom('PROG1', 40);

        // Minggu harus selalu tidak tersedia
        $sunday = Carbon::parse('2026-12-20');
        $this->assertFalse(
            BookingDetail::isSlotAvailable($room->id, $sunday->copy()->setTime(10, 0), $sunday->copy()->setTime(12, 0))
        );

        $workday = '2026-12-17';
        $approved = $this->createBookingWithDetail(
            $visitor,
            $room,
            $workday,
            '13:00:00',
            '15:00:00',
            BookingStatus::APPROVED,
            BookingDetailStatus::APPROVED
        );

        // Overlap penuh, awal, dan akhir ditolak
        $this->assertFalse(BookingDetail::isSlotAvailable($room->id, Carbon::parse("{$workday} 13:00"), Carbon::parse("{$workday} 15:00")));
        $this->assertFalse(BookingDetail::isSlotAvailable($room->id, Carbon::parse("{$workday} 12:00"), Carbon::parse("{$workday} 13:30")));
        $this->assertFalse(BookingDetail::isSlotAvailable($room->id, Carbon::parse("{$workday} 14:30"), Carbon::parse("{$workday} 16:00")));

        // Bersebelahan persis (11:00-13:00 dan 15:00-17:00) diperbolehkan
        $this->assertTrue(BookingDetail::isSlotAvailable($room->id, Carbon::parse("{$workday} 11:00"), Carbon::parse("{$workday} 13:00")));
        $this->assertTrue(BookingDetail::isSlotAvailable($room->id, Carbon::parse("{$workday} 15:00"), Carbon::parse("{$workday} 17:00")));

        // Exclude booking ID saat reschedule mengizinkan slot lama milik booking yang sama
        $this->assertTrue(
            BookingDetail::isSlotAvailable($room->id, Carbon::parse("{$workday} 13:00"), Carbon::parse("{$workday} 15:00"), $approved->id)
        );
    }

    public function test_slot_availability_handles_adjacent_5_char_and_8_char_lecture_sessions_without_false_conflict(): void
    {
        $period = $this->createActivePeriod();
        $sp = $this->createStudyProgram('72');
        $room = $this->createRoom('PROG1', 40);
        $dosen = $this->createUserWithRole('Dosen');
        $course = Course::create([
            'id' => 'IN231',
            'study_program_id' => $sp->id,
            'name' => 'Pemrograman Web',
            'sks' => 3,
            'is_active' => true,
        ]);

        // Simpan format 5-karakter seperti SQLite seeder ("09:30"-"11:10" & "15:00"-"17:30")
        $morningSched = Schedule::create([
            'period_id' => $period->id,
            'course_id' => $course->id,
            'room_id' => $room->id,
            'user_id' => $dosen->id,
            'type' => ScheduleType::THEORY,
            'class_code' => 'A',
            'day_of_week' => 4,
            'start_time' => '09:30',
            'end_time' => '11:10',
            'is_active' => true,
        ]);
        $afternoonSched = Schedule::create([
            'period_id' => $period->id,
            'course_id' => $course->id,
            'room_id' => $room->id,
            'user_id' => $dosen->id,
            'type' => ScheduleType::PRACTICUM,
            'class_code' => 'B',
            'day_of_week' => 4,
            'start_time' => '15:00',
            'end_time' => '17:30',
            'is_active' => true,
        ]);

        ScheduleSession::create([
            'schedule_id' => $morningSched->id,
            'week_no' => 12,
            'session_date' => '2026-12-17',
            'room_id' => $room->id,
            'start_time' => '09:30',
            'end_time' => '11:10',
            'is_active' => true,
        ]);
        ScheduleSession::create([
            'schedule_id' => $afternoonSched->id,
            'week_no' => 12,
            'session_date' => '2026-12-17',
            'room_id' => $room->id,
            'start_time' => '15:00',
            'end_time' => '17:30',
            'is_active' => true,
        ]);

        // 13:00-15:00 persis sebelum sesi 15:00 (5-char) TIDAK boleh dianggap bentrok
        $this->assertTrue(
            BookingDetail::isSlotAvailable($room->id, Carbon::parse('2026-12-17 13:00'), Carbon::parse('2026-12-17 15:00'))
        );

        // 11:00-12:00 bentrok dengan sesi 09:30-11:10 yang dibulatkan ke blok 11:30
        $this->assertFalse(
            BookingDetail::isSlotAvailable($room->id, Carbon::parse('2026-12-17 11:00'), Carbon::parse('2026-12-17 12:00'))
        );

        // 11:30-13:00 persis sesudah pembulatan blok 11:30 diperbolehkan
        $this->assertTrue(
            BookingDetail::isSlotAvailable($room->id, Carbon::parse('2026-12-17 11:30'), Carbon::parse('2026-12-17 13:00'))
        );

        // Sesi yang diliburkan (is_active = false) tidak memblokir booking
        ScheduleSession::where('schedule_id', $afternoonSched->id)->where('week_no', 12)->update(['is_active' => false]);
        $this->assertTrue(
            BookingDetail::isSlotAvailable($room->id, Carbon::parse('2026-12-17 15:00'), Carbon::parse('2026-12-17 17:00'))
        );
    }

    public function test_schedule_session_helpers_pad_seconds_and_prefer_non_gabung_candidates(): void
    {
        $this->assertNull(ScheduleSession::padSeconds(null));
        $this->assertSame('08:30:00', ScheduleSession::padSeconds('08:30'));
        $this->assertSame('08:30:00', ScheduleSession::padSeconds('08:30:00'));

        $this->assertTrue(ScheduleSession::isGabungName('Algoritma (Gabung SI)'));
        $this->assertFalse(ScheduleSession::isGabungName('Pemrograman Web'));

        // Non-gabung selalu menang atas gabung, meski schedule_id lebih besar
        $this->assertTrue(ScheduleSession::prefersCandidate(false, 99, true, 1));
        $this->assertFalse(ScheduleSession::prefersCandidate(true, 1, false, 99));

        // Jika sama-sama non-gabung, schedule_id lebih kecil menang
        $this->assertTrue(ScheduleSession::prefersCandidate(false, 5, false, 12));
        $this->assertFalse(ScheduleSession::prefersCandidate(false, 12, false, 5));
    }

    public function test_user_role_date_range_enforces_active_future_and_expired_tenures(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));

        $activeKaprodi = $this->createUserWithRole('Kepala_Prodi', [], '2026-09-01', '2027-02-01');
        $expiredKalab = $this->createUserWithRole('Kepala_Lab', [], '2025-01-01', '2026-12-14');
        $futureStaf = $this->createUserWithRole('Staf_Lab', [], '2026-12-16', '2027-06-30');
        $permanentAdmin = $this->createUserWithRole('Admin', [], null, null);
        $visitor = $this->createVisitor();

        $this->assertTrue($activeKaprodi->hasRole('Kepala_Prodi'));
        $this->assertTrue($activeKaprodi->isInternal());

        $this->assertFalse($expiredKalab->hasRole('Kepala_Lab'));
        $this->assertFalse($expiredKalab->isInternal());

        $this->assertFalse($futureStaf->hasRole('Staf_Lab'));
        $this->assertTrue($permanentAdmin->hasRole('Admin'));
        $this->assertFalse($visitor->isInternal());

        $activeIds = UserRole::query()->activeOn(Carbon::parse('2026-12-15'))->pluck('user_id')->all();
        $this->assertContains($activeKaprodi->id, $activeIds);
        $this->assertContains($permanentAdmin->id, $activeIds);
        $this->assertNotContains($expiredKalab->id, $activeIds);
        $this->assertNotContains($futureStaf->id, $activeIds);
    }

    public function test_booking_domain_rules_for_visitor_h2_cancel_and_change_permissions(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00:00'));

        $visitor = $this->createVisitor();
        $otherVisitor = $this->createVisitor();
        $staf = $this->createUserWithRole('Staf_Lab');
        $room = $this->createRoom('ADV1', 32);

        // H+3 (2026-12-18) > H-2: approved visitor boleh ubah dan batal
        $farApproved = $this->createBookingWithDetail(
            $visitor,
            $room,
            '2026-12-18',
            '10:00:00',
            '12:00:00',
            BookingStatus::APPROVED,
            BookingDetailStatus::APPROVED
        );
        $this->assertTrue($farApproved->canBeChangedBy($visitor));
        $this->assertTrue($farApproved->canBeCancelledBy($visitor));
        $this->assertFalse($farApproved->canBeChangedBy($otherVisitor));
        $this->assertFalse($farApproved->canBeCancelledBy($otherVisitor));

        // H+1 (2026-12-16) masuk jendela H-2: approved visitor tidak boleh ubah/batal, tapi internal staf boleh
        $nearApproved = $this->createBookingWithDetail(
            $visitor,
            $room,
            '2026-12-16',
            '10:00:00',
            '12:00:00',
            BookingStatus::APPROVED,
            BookingDetailStatus::APPROVED
        );
        $this->assertFalse($nearApproved->canBeChangedBy($visitor));
        $this->assertFalse($nearApproved->canBeCancelledBy($visitor));

        $nearStafBooking = $this->createBookingWithDetail(
            $staf,
            $room,
            '2026-12-16',
            '13:00:00',
            '15:00:00',
            BookingStatus::APPROVED,
            BookingDetailStatus::APPROVED
        );
        $this->assertTrue($nearStafBooking->canBeChangedBy($staf));
        $this->assertTrue($nearStafBooking->canBeCancelledBy($staf));
    }
}
