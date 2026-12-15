<?php

namespace Tests\Feature;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Enums\ScheduleType;
use App\Models\Booking;
use App\Models\BookingAttachment;
use App\Models\BookingDetail;
use App\Models\Course;
use App\Models\Schedule;
use App\Notifications\BookingFinalResultNotification;
use App\Support\BookingCalendarGenerator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\CreatesLabFixtures;
use Tests\TestCase;

class UatFeedbackImprovementsTest extends TestCase
{
    use CreatesLabFixtures;
    use RefreshDatabase;

    public function test_safe_reschedule_keeps_old_slot_locked_until_kalab_approves_and_preserves_on_reject(): void
    {
        Notification::fake();
        Storage::fake('local');

        $this->createActivePeriod();
        $prog1 = $this->createRoom('PROG1', 40);
        $int2 = $this->createRoom('INT2', 48);
        $visitor = $this->createVisitor();
        $otherVisitor = $this->createVisitor();
        $kalab = $this->createUserWithRole('Kepala_Lab');

        $oldDate = $this->nextWorkingDate(5);
        $newDate = $this->nextWorkingDate(7);

        $parent = $this->createBookingWithDetail(
            $visitor,
            $prog1,
            $oldDate,
            '09:00:00',
            '11:00:00',
            BookingStatus::APPROVED,
            BookingDetailStatus::APPROVED
        );
        Storage::disk('local')->put('booking_attachments/surat-hmif.pdf', '%PDF-1.4 sample');
        $att = BookingAttachment::create([
            'booking_id' => $parent->id,
            'original_name' => 'surat-hmif.pdf',
            'stored_path' => 'booking_attachments/surat-hmif.pdf',
            'created_at' => now(),
        ]);

        // 1. Visitor mengajukan pindah dari PROG1 ke INT2
        $rescheduleResp = $this->actingAs($visitor)->put(route('bookings.update', $parent), [
            'notes' => 'Butuh kapasitas lebih besar di INT2.',
            'slots' => [[
                'room_id' => $int2->id,
                'date' => $newDate,
                'start' => '13:00',
                'end' => '15:00',
            ]],
        ]);
        $rescheduleResp->assertRedirect();

        $child = Booking::where('parent_booking_id', $parent->id)->firstOrFail();
        $this->assertSame(BookingStatus::PENDING_KALAB, $child->status);

        // Slot lama PROG1 MASIH terkunci APPROVED & tidak boleh dipinjam orang lain selama pending
        $this->assertSame(BookingStatus::APPROVED, $parent->fresh()->status);
        $this->assertFalse(BookingDetail::isSlotAvailable(
            $prog1->id,
            Carbon::parse("{$oldDate} 09:00"),
            Carbon::parse("{$oldDate} 11:00")
        ));

        // Lampiran booking asal tetap bisa diakses dari halaman reschedule oleh Kalab
        $this->actingAs($kalab)->get(route('bookings.show', $child))
            ->assertOk()
            ->assertSee('surat-hmif.pdf')
            ->assertSee("Peminjaman #{$parent->id}");
        $this->actingAs($kalab)->get(route('bookings.attachments.show', [$child, $att]))->assertOk();

        // Tidak boleh mengajukan reschedule ganda selagi masih ada permohonan pending
        $this->assertFalse($parent->fresh()->canBeChangedBy($visitor));

        // 2. Jika Kalab MENOLAK perubahan -> slot lama PROG1 tetap aman APPROVED
        $this->actingAs($kalab)->post(route('approvals.decideKalab', $child), [
            'status' => 'rejected',
            'approved_details' => [],
            'notes' => 'INT2 sedang maintenance.',
        ])->assertRedirect(route('approvals.index'));

        $this->assertSame(BookingStatus::REJECTED, $child->fresh()->status);
        $this->assertSame(BookingStatus::APPROVED, $parent->fresh()->status);
        $this->assertSame(BookingDetailStatus::APPROVED, $parent->fresh()->details->first()->status);
        $this->assertFalse(BookingDetail::isSlotAvailable(
            $prog1->id,
            Carbon::parse("{$oldDate} 09:00"),
            Carbon::parse("{$oldDate} 11:00")
        ));

        // 3. Peminjam mengajukan ulang ke slot yang beririsan jam dengan slot lamanya sendiri (PROG1 10:00-12:00)
        $this->assertTrue($parent->fresh()->canBeChangedBy($visitor));
        $availResp = $this->actingAs($visitor)->getJson(route('availability', [
            'room_id' => $prog1->id,
            'date' => $oldDate,
            'exclude_booking_id' => $parent->id,
        ]));
        $availResp->assertOk()->assertExactJson(['unavailable' => [], 'pending' => []]);

        // Visitor lain tidak boleh menyalahgunakan exclude_booking_id milik orang lain
        $otherAvailResp = $this->actingAs($otherVisitor)->getJson(route('availability', [
            'room_id' => $prog1->id,
            'date' => $oldDate,
            'exclude_booking_id' => $parent->id,
        ]));
        $otherAvailResp->assertOk();
        $this->assertCount(1, $otherAvailResp->json('unavailable'));

        $this->actingAs($visitor)->put(route('bookings.update', $parent), [
            'notes' => 'Geser 1 jam lebih siang di PROG1.',
            'slots' => [[
                'room_id' => $prog1->id,
                'date' => $oldDate,
                'start' => '10:00',
                'end' => '12:00',
            ]],
        ])->assertRedirect();

        $child2 = $parent->fresh()->activePendingReschedule();
        $this->assertNotNull($child2);
        $child2Detail = $child2->details()->firstOrFail();

        // 4. Kalab MENYETUJUI child2 -> child2 APPROVED & parent otomatis CANCELLED (slot 09:00-10:00 terbuka!)
        $this->actingAs($kalab)->post(route('approvals.decideKalab', $child2), [
            'status' => 'approved',
            'approved_details' => [$child2Detail->getRouteKey()],
            'notes' => 'Disetujui geser jam.',
        ])->assertRedirect(route('approvals.index'));

        $this->assertSame(BookingStatus::APPROVED, $child2->fresh()->status);
        $this->assertSame(BookingStatus::CANCELLED, $parent->fresh()->status);
        $this->assertSame(BookingDetailStatus::CANCELLED, $parent->fresh()->details->first()->status);
        $this->assertTrue(BookingDetail::isSlotAvailable(
            $prog1->id,
            Carbon::parse("{$oldDate} 09:00"),
            Carbon::parse("{$oldDate} 10:00")
        ));
        $this->assertFalse(BookingDetail::isSlotAvailable(
            $prog1->id,
            Carbon::parse("{$oldDate} 10:00"),
            Carbon::parse("{$oldDate} 12:00")
        ));
    }

    public function test_dashboard_shows_multi_pending_counts_keeps_slots_draggable_and_prioritizes_approved(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-14 08:00:00'));

        $period = $this->createActivePeriod();
        $prog1 = $this->createRoom('PROG1', 40);
        $visitorA = $this->createVisitor();
        $visitorB = $this->createVisitor();
        $visitorC = $this->createVisitor();

        // Jumat minggu ke-1 = 2026-09-18 (>= H+2 dari 2026-09-14)
        $targetDate = '2026-09-18';

        // 2 pengajuan pending saling beririsan sebagian: 09:00-11:00 dan 10:00-12:00
        $this->createBookingWithDetail($visitorA, $prog1, $targetDate, '09:00', '11:00', BookingStatus::PENDING_KAPRODI, BookingDetailStatus::PENDING);
        $this->createBookingWithDetail($visitorB, $prog1, $targetDate, '10:00', '12:00', BookingStatus::PENDING_KALAB, BookingDetailStatus::PENDING);

        // Slot lain yang punya pending lebih dulu DAN approved lebih baru -> approved harus tetap menang!
        $this->createBookingWithDetail($visitorA, $prog1, $targetDate, '14:00', '15:00', BookingStatus::PENDING_KAPRODI, BookingDetailStatus::PENDING);
        $this->createBookingWithDetail($visitorC, $prog1, $targetDate, '14:00', '15:00', BookingStatus::APPROVED, BookingDetailStatus::APPROVED, [
            'pic_name' => 'Tim Disetujui Final',
        ]);

        $response = $this->actingAs($visitorA)->get(route('home', [
            'period_id' => $period->id,
            'week' => 1,
            'day' => 5,
        ]));

        $response->assertOk();
        $response->assertSee('1 Pending Peminjaman');
        $response->assertSee('2 Pending Peminjaman');
        $response->assertSee('data-pending-count="1"', false);
        $response->assertSee('data-pending-count="2"', false);
        // Pastikan sel pending bookable memiliki class pending-slot + empty-slot & data-bookable="1" agar tetap dapat di-drag
        $this->assertMatchesRegularExpression(
            '/<td[^>]*class="[^"]*pending-slot[^"]*empty-slot[^"]*"[^>]*data-bookable="1"[^>]*data-pending-count="2"/s',
            $response->getContent()
        );
        // Pastikan booking disetujui tidak tertimpa oleh pending lebih awal
        $response->assertSee('Peminjaman oleh t.d.f');
        // Pastikan elemen UI baru: denah interaktif minimal, sticky legend, & container agenda mobile otomatis tersedia
        $response->assertSee('floorplan-room-zone', false);
        $response->assertSee('id="btnToggleFloorplan"', false);
        $response->assertSee('id="scheduleStickyLegend"', false);
        $response->assertSee('id="scheduleAgendaContainer"', false);
        // Pastikan elemen yang diminta dihapus tidak lagi dirender
        $response->assertDontSee('id="btnViewGrid"', false);
        $response->assertDontSee('id="btnViewAgenda"', false);
        $response->assertDontSee('id="floorplanRoomInspector"', false);
        $response->assertDontSee('floorplan-room-tag-bg', false);
        $response->assertDontSee('floorplan-legend-pill', false);
        $response->assertDontSee('Ringkasan okupansi');
        $response->assertDontSee('Sembunyikan Denah');

        Carbon::setTestNow();
    }

    public function test_google_calendar_link_and_approval_email_without_ics_or_mode_badges(): void
    {
        Notification::fake();

        $this->createActivePeriod();
        $prog1 = $this->createRoom('PROG1', 40);
        $visitor = $this->createVisitor();
        $kalab = $this->createUserWithRole('Kepala_Lab');
        $targetDate = $this->nextWorkingDate(6);

        $booking = $this->createBookingWithDetail(
            $visitor,
            $prog1,
            $targetDate,
            '13:00:00',
            '15:00:00',
            BookingStatus::PENDING_KALAB,
            BookingDetailStatus::PENDING,
            ['purpose' => 'Workshop Laravel 12']
        );
        $detail = $booking->details->first();

        // Halaman persetujuan Kalab tidak lagi menampilkan badge "Mode Persetujuan Kepala Lab (Checklist Ruangan)"
        $this->actingAs($kalab)->get(route('bookings.show', $booking))
            ->assertOk()
            ->assertDontSee('Mode Persetujuan Kepala Lab (Checklist Ruangan)')
            ->assertDontSee('Mode Persetujuan Kaprodi (Checklist Ruangan)');

        // Kalab menyetujui -> email final menyertakan tautan Google Calendar tanpa lampiran .ics
        $this->actingAs($kalab)->post(route('approvals.decideKalab', $booking), [
            'status' => 'approved',
            'approved_details' => [$detail->getRouteKey()],
            'notes' => 'Silakan gunakan Lab PROG1.',
        ])->assertRedirect(route('approvals.index'));

        Notification::assertSentTo($visitor, BookingFinalResultNotification::class, function (BookingFinalResultNotification $notif) use ($visitor): bool {
            $mail = $notif->toMail($visitor);
            $hasNoIcs = empty($mail->rawAttachments);
            $hasGcal = collect($mail->introLines)->contains(
                fn (string $line): bool => str_contains($line, 'calendar.google.com/calendar/render')
            );

            return $hasNoIcs && $hasGcal;
        });

        // Pemilik melihat tombol + Google Calendar dan tidak ada fitur unduh .ics
        $showResp = $this->actingAs($visitor)->get(route('bookings.show', $booking));
        $showResp->assertOk()
            ->assertSee('calendar.google.com/calendar/render', false)
            ->assertSee('+ Google Calendar')
            ->assertDontSee('Unduh Kalender (.ics)')
            ->assertDontSee('btnDownloadIcs');

        // Rute .ics sudah dihapus -> 404
        $this->actingAs($visitor)->get("/bookings/{$booking->id}/calendar.ics")->assertNotFound();

        // Unit check Google Calendar URL
        $gcal = BookingCalendarGenerator::googleCalendarUrl($booking->fresh(), $detail->fresh());
        $this->assertStringContainsString('action=TEMPLATE', $gcal);
        $this->assertStringContainsString('ctz=Asia%2FJakarta', $gcal);
    }

    public function test_usage_report_excel_export_print_view_and_rbac(): void
    {
        $period = $this->createActivePeriod();
        $sp = $this->createStudyProgram('72');
        $prog1 = $this->createRoom('PROG1', 40);
        $dosen = $this->createUserWithRole('Dosen');
        $visitor = $this->createVisitor();
        $staf = $this->createUserWithRole('Staf_Lab');
        $kaprodi = $this->createUserWithRole('Kepala_Prodi');
        $kalab = $this->createUserWithRole('Kepala_Lab');
        $admin = $this->createUserWithRole('Admin');

        $course = Course::create([
            'id' => 'IN101',
            'study_program_id' => $sp->id,
            'name' => 'Pemrograman Web',
            'is_active' => true,
        ]);

        Schedule::create([
            'period_id' => $period->id,
            'course_id' => $course->id,
            'class_code' => 'A',
            'type' => ScheduleType::PRACTICUM,
            'day_of_week' => 1,
            'user_id' => $dosen->id,
            'room_id' => $prog1->id,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ]);
        $period->generateScheduleSessions();

        $this->createBookingWithDetail(
            $visitor,
            $prog1,
            '2026-09-18',
            '13:00:00',
            '16:00:00',
            BookingStatus::APPROVED,
            BookingDetailStatus::APPROVED,
            ['purpose' => 'Pelatihan Cloud Computing']
        );

        // RBAC: Visitor, Dosen, Staf_Lab, Kepala_Prodi -> 403; Kepala_Lab & Admin -> 200
        foreach ([$visitor, $dosen, $staf, $kaprodi] as $denied) {
            $this->actingAs($denied)->get(route('admin.reports.usage'))->assertForbidden();
            $this->actingAs($denied)->get(route('admin.reports.usage.excel'))->assertForbidden();
            $this->actingAs($denied)->get(route('admin.reports.usage.print'))->assertForbidden();
        }

        foreach ([$kalab, $admin] as $allowed) {
            $this->actingAs($allowed)->get(route('admin.reports.usage', [
                'date_from' => '2026-09-14',
                'date_to' => '2026-09-19',
            ]))
                ->assertOk()
                ->assertSee('PROG1 (40)')
                ->assertSee('Pelatihan Cloud Computing')
                ->assertSee('Ekspor Excel (.xlsx)')
                ->assertSee('Cetak / Simpan PDF');
        }

        // Print view merender kop laporan dan total jam akurat
        $this->actingAs($kalab)->get(route('admin.reports.usage.print', [
            'date_from' => '2026-09-14',
            'date_to' => '2026-09-19',
        ]))
            ->assertOk()
            ->assertSee('Laporan Rekapitulasi Penggunaan Ruangan')
            ->assertSee('Pelatihan Cloud Computing');

        // Ekspor Excel menghasilkan berkas .xlsx valid dengan 3 sheet secara langsung tanpa menulis ke DB activity_log
        $excelResp = $this->actingAs($kalab)->get(route('admin.reports.usage.excel', [
            'period_id' => $period->id,
            'date_from' => '2026-09-14',
            'date_to' => '2027-01-29',
        ]));
        $excelResp->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $excelResp->headers->get('content-type')
        );

        $tmpFile = tempnam(sys_get_temp_dir(), 'rpt_').'.xlsx';
        file_put_contents($tmpFile, $excelResp->streamedContent());
        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $this->assertSame(['Rekap Utilisasi', 'Rincian Peminjaman', 'Log Audit'], $spreadsheet->getSheetNames());
            $this->assertSame('PROG1', (string) $spreadsheet->getSheet(0)->getCell('A2')->getValue());
            $this->assertSame(1, (int) $spreadsheet->getSheet(0)->getCell('F2')->getValue());
            $this->assertEquals(3.0, (float) $spreadsheet->getSheet(0)->getCell('G2')->getValue());
            $this->assertSame('Pelatihan Cloud Computing', (string) $spreadsheet->getSheet(1)->getCell('E2')->getValue());
        } finally {
            @unlink($tmpFile);
        }

        $this->assertDatabaseMissing('activity_log', [
            'action' => 'export_report',
        ]);
    }

    public function test_booking_create_clearly_states_optional_supporting_document_guidance(): void
    {
        $this->createActivePeriod();
        $this->createRoom('PROG1', 40);
        $visitor = $this->createVisitor();

        $this->actingAs($visitor)->get(route('bookings.create'))
            ->assertOk()
            ->assertSee('Opsional (Tidak Wajib)')
            ->assertSee('Tidak wajib diisi untuk seluruh peran')
            ->assertSee('Disarankan dilampirkan');
    }
}
