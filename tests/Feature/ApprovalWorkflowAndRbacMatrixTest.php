<?php

namespace Tests\Feature;

use App\Enums\BookingDetailStatus;
use App\Enums\BookingStatus;
use App\Imports\ScheduleImport;
use App\Models\Booking;
use App\Models\BookingAttachment;
use App\Models\Course;
use App\Models\Schedule;
use App\Models\StudyProgram;
use App\Notifications\BookingApprovedByKaprodiNotification;
use App\Notifications\BookingFinalResultNotification;
use App\Notifications\BookingSubmittedRequesterNotification;
use App\Notifications\NewBookingSubmittedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLabFixtures;
use Tests\TestCase;

class ApprovalWorkflowAndRbacMatrixTest extends TestCase
{
    use CreatesLabFixtures;
    use RefreshDatabase;

    public function test_full_tiered_approval_dispatches_notifications_and_records_audit_trail(): void
    {
        Notification::fake();
        Storage::fake('local');

        $this->createActivePeriod();
        $room = $this->createRoom('PROG1', 40);
        $visitor = $this->createVisitor();
        $kaprodi = $this->createUserWithRole('Kepala_Prodi');
        $kalab = $this->createUserWithRole('Kepala_Lab');
        $bookingDate = $this->nextWorkingDate(5);

        $pdf = UploadedFile::fake()->create('Surat_Pelatihan.pdf', 120, 'application/pdf');

        // 1. Visitor submit -> PENDING_KAPRODI + notif ke requester & Kaprodi
        $storeResp = $this->actingAs($visitor)->post(route('bookings.store'), [
            'pic_name' => 'HMIF Maranatha',
            'pic_phone' => '081298765432',
            'purpose' => 'Pelatihan Pengembangan Web HMIF',
            'attachment' => $pdf,
            'slots' => [[
                'room_id' => $room->id,
                'date' => $bookingDate,
                'start' => '13:00',
                'end' => '15:00',
            ]],
        ]);

        $booking = Booking::with('details')->firstOrFail();
        $storeResp->assertRedirect(route('bookings.show', $booking));
        $this->assertSame(BookingStatus::PENDING_KAPRODI, $booking->status);

        Notification::assertSentTo($visitor, BookingSubmittedRequesterNotification::class);
        Notification::assertSentTo($kaprodi, NewBookingSubmittedNotification::class);

        $detailKey = $booking->details->first()->getRouteKey();

        // 2. Kaprodi menyetujui -> PENDING_KALAB + notif ke Kalab
        $this->actingAs($kaprodi)
            ->post(route('approvals.decideKaprodi', $booking), [
                'checklist_mode' => '1',
                'status' => 'approved',
                'approved_details' => [$detailKey],
                'notes' => 'Disetujui prodi untuk kegiatan HMIF.',
            ])
            ->assertRedirect(route('approvals.index'));

        $booking->refresh();
        $this->assertSame(BookingStatus::PENDING_KALAB, $booking->status);
        Notification::assertSentTo($kalab, BookingApprovedByKaprodiNotification::class);

        // 3. Kalab menyetujui -> APPROVED + notif hasil akhir ke Visitor
        $this->actingAs($kalab)
            ->post(route('approvals.decideKalab', $booking), [
                'checklist_mode' => '1',
                'status' => 'approved',
                'approved_details' => [$detailKey],
                'notes' => 'Disetujui Kepala Lab. Koordinasi dengan staf 15 menit sebelum acara.',
            ])
            ->assertRedirect(route('approvals.index'));

        $booking->refresh();
        $this->assertSame(BookingStatus::APPROVED, $booking->status);
        $this->assertSame(BookingDetailStatus::APPROVED, $booking->details->first()->status);
        Notification::assertSentTo($visitor, BookingFinalResultNotification::class);

        $this->assertDatabaseHas('activity_log', ['action' => 'create', 'subject_id' => (string) $booking->id]);
        $this->assertDatabaseHas('activity_log', ['action' => 'approve', 'user_id' => $kaprodi->id, 'subject_id' => (string) $booking->id]);
        $this->assertDatabaseHas('activity_log', ['action' => 'approve', 'user_id' => $kalab->id, 'subject_id' => (string) $booking->id]);
    }

    public function test_booking_store_rejects_outside_operating_hours_and_overlapping_approved_slot(): void
    {
        Notification::fake();

        $this->createActivePeriod();
        $room = $this->createRoom('PROG2', 32);
        $visitorA = $this->createVisitor();
        $visitorB = $this->createVisitor();
        $date = $this->nextWorkingDate(6);

        // Di luar jam operasional (06:30 < 07:00)
        $this->actingAs($visitorA)
            ->post(route('bookings.store'), [
                'pic_name' => 'Panitia A',
                'pic_phone' => '081200001111',
                'purpose' => 'Sesi Pagi Terlalu Awal',
                'slots' => [[
                    'room_id' => $room->id,
                    'date' => $date,
                    'start' => '06:30',
                    'end' => '08:00',
                ]],
            ])
            ->assertSessionHasErrors('slots');

        // Booking A sudah disetujui pada 13:00-15:00
        $this->createBookingWithDetail(
            $visitorA,
            $room,
            $date,
            '13:00:00',
            '15:00:00',
            BookingStatus::APPROVED,
            BookingDetailStatus::APPROVED
        );

        // Booking B beririsan 14:00-16:00 harus ditolak
        $this->actingAs($visitorB)
            ->post(route('bookings.store'), [
                'pic_name' => 'Panitia B',
                'pic_phone' => '081200002222',
                'purpose' => 'Sesi Bentrok',
                'slots' => [[
                    'room_id' => $room->id,
                    'date' => $date,
                    'start' => '14:00',
                    'end' => '16:00',
                ]],
            ])
            ->assertSessionHasErrors('slots');
    }

    public function test_rbac_matrix_across_all_roles_and_booking_ownership_boundaries(): void
    {
        Storage::fake('local');

        $this->createActivePeriod();
        $room = $this->createRoom('INT1', 36);

        $visitor = $this->createVisitor();
        $otherVisitor = $this->createVisitor();
        $dosen = $this->createUserWithRole('Dosen');
        $staf = $this->createUserWithRole('Staf_Lab');
        $kaprodi = $this->createUserWithRole('Kepala_Prodi');
        $kalab = $this->createUserWithRole('Kepala_Lab');
        $admin = $this->createUserWithRole('Admin');

        $booking = $this->createBookingWithDetail($visitor, $room, $this->nextWorkingDate(5));
        Storage::disk('local')->put('booking_attachments/sample.pdf', '%PDF-1.4 sample');
        $attachment = BookingAttachment::create([
            'booking_id' => $booking->id,
            'original_name' => 'sample.pdf',
            'stored_path' => 'booking_attachments/sample.pdf',
            'created_at' => now(),
        ]);

        // Guest selalu redirect ke /login untuk route privat
        foreach (['/bookings', '/approvals', '/logs', '/admin/users', '/admin/periods', '/admin/master/rooms'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        // Matriks akses GET per role: [url => expectedStatus]
        $matrix = [
            'Visitor' => [
                'user' => $visitor,
                'rules' => [
                    '/bookings' => 200,
                    '/approvals' => 403,
                    '/logs' => 403,
                    '/admin/users' => 403,
                    '/admin/periods' => 403,
                    '/admin/master/rooms' => 403,
                    '/admin/schedules/import' => 403,
                ],
            ],
            'Dosen' => [
                'user' => $dosen,
                'rules' => [
                    '/bookings' => 200,
                    '/approvals' => 403,
                    '/logs' => 403,
                    '/admin/users' => 403,
                    '/admin/periods' => 403,
                    '/admin/master/rooms' => 403,
                    '/admin/schedules/import' => 403,
                ],
            ],
            'Staf_Lab' => [
                'user' => $staf,
                'rules' => [
                    '/bookings' => 200,
                    '/approvals' => 403,
                    '/logs' => 200,
                    '/admin/users' => 200,
                    '/admin/periods' => 403,
                    '/admin/master/rooms' => 403,
                    '/admin/schedules/import' => 403,
                ],
            ],
            'Kepala_Prodi' => [
                'user' => $kaprodi,
                'rules' => [
                    '/bookings' => 200,
                    '/approvals' => 200,
                    '/logs' => 200,
                    '/admin/users' => 403,
                    '/admin/periods' => 403,
                    '/admin/master/rooms' => 403,
                    '/admin/schedules/import' => 403,
                ],
            ],
            'Kepala_Lab' => [
                'user' => $kalab,
                'rules' => [
                    '/bookings' => 200,
                    '/approvals' => 200,
                    '/logs' => 200,
                    '/admin/users' => 200,
                    '/admin/periods' => 403,
                    '/admin/master/rooms' => 403,
                    '/admin/schedules/import' => 200,
                ],
            ],
            'Admin' => [
                'user' => $admin,
                'rules' => [
                    '/bookings' => 200,
                    '/approvals' => 403,
                    '/logs' => 200,
                    '/admin/users' => 200,
                    '/admin/periods' => 200,
                    '/admin/master/rooms' => 200,
                    '/admin/schedules/import' => 200,
                ],
            ],
        ];

        foreach ($matrix as $roleLabel => $entry) {
            foreach ($entry['rules'] as $url => $expectedStatus) {
                $resp = $this->actingAs($entry['user'])->get($url);
                $this->assertSame(
                    $expectedStatus,
                    $resp->getStatusCode(),
                    "Role {$roleLabel} pada {$url} seharusnya HTTP {$expectedStatus}, mendapat {$resp->getStatusCode()}"
                );
            }
        }

        // Batas kepemilikan: Visitor lain dilarang melihat detail/lampiran atau membatalkan booking milik Visitor pertama
        $this->actingAs($otherVisitor)->get(route('bookings.show', $booking))->assertForbidden();
        $this->actingAs($otherVisitor)->get(route('bookings.attachments.show', [$booking, $attachment]))->assertForbidden();
        $this->actingAs($otherVisitor)->post(route('bookings.cancel', $booking))->assertForbidden();

        // Staf/Kaprodi/Kalab tidak bisa menembak endpoint approval milik role lain
        $this->actingAs($kalab)->post(route('approvals.decideKaprodi', $booking), ['status' => 'approved'])->assertForbidden();
        $this->actingAs($staf)->post(route('approvals.decideKalab', $booking), ['status' => 'approved'])->assertForbidden();
    }

    public function test_login_quick_fill_dosen_uses_seeded_doubled_nik_password(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee("quickFill('dosen@example.com', 'DOSENDOSEN')", false);
    }

    public function test_schedule_import_upserts_existing_schedule_by_natural_unique_key(): void
    {
        $this->seedCoreRoles();
        $this->createStudyProgram('00', ['name' => 'Undefined']);
        $this->createStudyProgram('72', ['name' => 'Teknik Informatika']);
        $this->createStudyProgram('73', ['name' => 'Sistem Informasi']);

        $period = $this->createActivePeriod();
        $this->createRoom('PROG2', 32);
        $this->createRoom('ADV1', 32);
        $lecturer = $this->createUserWithRole('Dosen', ['id' => '710071', 'email' => '710071@maranatha.ac.id']);

        Course::create([
            'id' => 'SIB001202373',
            'study_program_id' => '73',
            'name' => 'Sistem Informasi',
            'is_active' => true,
        ]);

        // Simulasikan data awal dari ScheduleSeeder dengan format waktu 5-karakter (HH:MM)
        DB::table('schedule')->insert([
            'period_id' => $period->id,
            'course_id' => 'SIB001202373',
            'class_code' => 'A',
            'type' => 0,
            'day_of_week' => 1,
            'user_id' => $lecturer->id,
            'room_id' => 'PROG2',
            'start_time' => '07:00',
            'end_time' => '09:30',
            'sks' => '2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $import = new ScheduleImport($period);

        // 1. Re-import jam sama (dinormalisasi jadi 07:00:00) tidak boleh memicu UNIQUE constraint violation
        $import->collection(new Collection([
            new Collection(['Semester', 'Kode', 'Nama Indonesia', 'NIK', 'Dosen', 'KodeKelas', 'Hari Text', 'JamAwal', 'JamAkhir', 'Ruang']),
            new Collection(['20261', 'SIB001202373', 'Sistem Informasi', '710071', 'Dosen SI', 'A', 'Senin', '07:00', '09:30', 'Lab PROG 2']),
        ]));

        // 2. Re-import revisi (pindah ruang & jam) harus memperbarui baris natural key yang sama
        $import->collection(new Collection([
            new Collection(['Semester', 'Kode', 'Nama Indonesia', 'NIK', 'Dosen', 'KodeKelas', 'Hari Text', 'JamAwal', 'JamAkhir', 'Ruang']),
            new Collection(['20261', 'SIB001202373', 'Sistem Informasi', '710071', 'Dosen SI', 'A', 'Senin', '09:30', '12:00', 'Lab ADV 1']),
        ]));

        $this->assertSame(1, Schedule::count());
        $updated = Schedule::firstOrFail();
        $this->assertSame('ADV1', $updated->room_id);
        $this->assertSame('09:30:00', $updated->start_time);
        $this->assertSame('12:00:00', $updated->end_time);
    }
}
