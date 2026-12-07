<?php

namespace App\Imports;

use App\Models\Course;
use App\Models\Period;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Concerns\ToCollection;

class ScheduleImport implements ToCollection
{
    private const ROOM_MAPPING = [
        'lab adv 1' => 'ADV1',
        'lab adv 2' => 'ADV2',
        'lab adv 3' => 'ADV3',
        'lab adv 4' => 'ADV4',
        'lab adv1' => 'ADV1',
        'lab adv2' => 'ADV2',
        'lab adv3' => 'ADV3',
        'lab adv4' => 'ADV4',
        'lab prog 1' => 'PROG1',
        'lab prog 2' => 'PROG2',
        'lab prog1' => 'PROG1',
        'lab prog2' => 'PROG2',
        'lab database' => 'DB',
        'lab db' => 'DB',
        'lab enterprise 1' => 'ENT1',
        'lab enterprise 2' => 'ENT2',
        'lab ent 1' => 'ENT1',
        'lab ent 2' => 'ENT2',
        'lab ent1' => 'ENT1',
        'lab ent2' => 'ENT2',
        'lab multimedia' => 'MMD',
        'lab mmd' => 'MMD',
        'lab networking' => 'Network',
        'lab network' => 'Network',
        'lab intelligence 1' => 'INT1',
        'lab intelligence 2' => 'INT2',
        'lab int 1' => 'INT1',
        'lab int 2' => 'INT2',
        'lab int1' => 'INT1',
        'lab int2' => 'INT2',
    ];

    private const DAY_MAPPING = [
        'senin' => 1,
        'selasa' => 2,
        'rabu' => 3,
        'kamis' => 4,
        'jumat' => 5,
        "jum'at" => 5,
        'sabtu' => 6,
    ];

    protected Period $period;
    protected int $importedCount = 0;
    protected int $skippedCount = 0;
    protected array $skippedInactiveCourses = [];

    public function __construct(Period $period)
    {
        $this->period = $period;
    }

    public function collection(Collection $rows): void
    {
        $now = now();
        $dosenRoleId = Role::where('name', 'Dosen')->value('id');
        $validProdiIds = StudyProgram::pluck('id')->all();

        DB::transaction(function () use ($rows, $now, $dosenRoleId, $validProdiIds) {
            $headerMap = [];
            $seenTypesByCourse = [];
            $existingCourses = Course::all()->keyBy('id');

            foreach ($rows as $row) {
                $detectedHeaders = $this->detectHeaderRow($row);
                if ($detectedHeaders !== null) {
                    $headerMap = $detectedHeaders;
                    continue;
                }

                $kodeMk = $this->readRowValue($row, $headerMap, ['kode', 'kode mk', 'kode_mk'], 1);
                $namaMk = $this->readRowValue($row, $headerMap, ['nama indonesia', 'mata kuliah', 'nama'], 2);
                $sksRaw = $this->readRowValue($row, $headerMap, ['sks buku', 'sks_buku', 'sks real', 'sks_real', 'sks'], null);
                $nik = $this->readRowValue($row, $headerMap, ['nik', 'dosen_id'], 3);
                $dosenNama = $this->readRowValue($row, $headerMap, ['dosen', 'nama dosen'], 4);
                $kodeKelas = $this->readRowValue($row, $headerMap, ['kodekelas', 'kode kelas', 'kelas'], 5);
                if (! $kodeKelas) {
                    $kodeKelas = 'A';
                }
                $hariText = $this->readRowValue($row, $headerMap, ['hari text', 'hari'], 6);
                $jamAwal = $this->readRowValue($row, $headerMap, ['jamawal', 'jam awal'], 7);
                $jamAkhir = $this->readRowValue($row, $headerMap, ['jamakhir', 'jam akhir'], 8);
                $ruangText = $this->readRowValue($row, $headerMap, ['ruang', 'ruangan'], 9);

                if (! $kodeMk || ! $ruangText || ! $hariText || ! $jamAwal || ! $jamAkhir) {
                    $this->skippedCount++;
                    continue;
                }

                $cleanKodeMk = trim((string) $kodeMk);
                $existingCourse = $existingCourses->get($cleanKodeMk);
                if ($existingCourse && ! $existingCourse->is_active) {
                    $this->skippedCount++;
                    $this->skippedInactiveCourses[$cleanKodeMk] = true;
                    continue;
                }

                $cleanRuang = strtolower(trim((string) $ruangText));
                if (! isset(self::ROOM_MAPPING[$cleanRuang])) {
                    $this->skippedCount++;
                    continue;
                }
                $roomId = self::ROOM_MAPPING[$cleanRuang];

                $cleanHari = strtolower(trim((string) $hariText));
                $dayOfWeek = null;
                if (isset(self::DAY_MAPPING[$cleanHari])) {
                    $dayOfWeek = self::DAY_MAPPING[$cleanHari];
                }
                if (! $dayOfWeek) {
                    $this->skippedCount++;
                    continue;
                }

                $startTime = $this->normalizeTime($jamAwal);
                $endTime = $this->normalizeTime($jamAkhir);
                if (! $startTime || ! $endTime) {
                    $this->skippedCount++;
                    continue;
                }

                $mainTitleForType = preg_replace('/\(Gabung\b.*$/iu', '', (string) $namaMk);
                if (stripos((string) $mainTitleForType, 'praktikum') !== false) {
                    $type = 1;
                } else {
                    $type = 0;
                }

                if ($sksRaw !== null && $sksRaw !== '') {
                    $sks = trim((string) $sksRaw);
                } elseif ($type === 1) {
                    $sks = '1';
                } else {
                    $sks = '2';
                }

                $userId = $this->syncLecturer($nik, $dosenNama, $validProdiIds, $dosenRoleId, $now);

                $courseProdi = '72';
                if (str_starts_with($cleanKodeMk, 'SIB') || str_ends_with($cleanKodeMk, '73')) {
                    $courseProdi = '73';
                }

                $seenTypesByCourse[$cleanKodeMk][$type] = true;
                $rawCourseTitle = $cleanKodeMk;
                if ($namaMk) {
                    $rawCourseTitle = (string) $namaMk;
                }
                $masterCourseName = $this->resolveMasterCourseName(
                    $rawCourseTitle,
                    count($seenTypesByCourse[$cleanKodeMk]) > 1
                );

                Course::updateOrInsert(
                    ['id' => $cleanKodeMk],
                    [
                        'study_program_id' => $courseProdi,
                        'name' => $masterCourseName,
                        'is_active' => true,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );

                if (! $existingCourse) {
                    $existingCourses->put($cleanKodeMk, Course::find($cleanKodeMk));
                }

                $shortClassCode = substr((string) $kodeKelas, 0, 3);
                if (! $shortClassCode) {
                    $shortClassCode = 'A';
                }

                Schedule::updateOrInsert(
                    [
                        'period_id' => $this->period->id,
                        'course_id' => $cleanKodeMk,
                        'class_code' => $shortClassCode,
                        'type' => $type,
                        'day_of_week' => $dayOfWeek,
                        'start_time' => $startTime,
                        'room_id' => $roomId,
                    ],
                    [
                        'user_id' => $userId,
                        'end_time' => $endTime,
                        'sks' => $sks,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );

                $this->importedCount++;
            }

            $this->period->generateScheduleSessions();
        });
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function getSkippedInactiveCourses(): array
    {
        return array_keys($this->skippedInactiveCourses);
    }

    private function detectHeaderRow(Collection $row): ?array
    {
        $firstCell = strtolower(trim((string) ($row[0] ?? '')));
        $secondCell = strtolower(trim((string) ($row[1] ?? '')));

        if (! str_contains($firstCell, 'semester') && ! str_contains($secondCell, 'kode')) {
            return null;
        }

        $headerMap = [];
        foreach ($row as $colIdx => $colName) {
            $headerMap[strtolower(trim((string) $colName))] = $colIdx;
        }

        return $headerMap;
    }

    private function readRowValue(Collection $row, array $headerMap, array $keys, ?int $defaultIndex): mixed
    {
        $val = null;
        $found = false;

        foreach ($keys as $key) {
            $lowerKey = strtolower($key);
            if (isset($headerMap[$lowerKey]) && isset($row[$headerMap[$lowerKey]])) {
                $val = $row[$headerMap[$lowerKey]];
                $found = true;
                break;
            }
        }

        if (! $found && $defaultIndex !== null && isset($row[$defaultIndex])) {
            $val = $row[$defaultIndex];
            $found = true;
        }

        if (! $found) {
            return null;
        }

        if (is_string($val)) {
            return trim($val);
        }

        return $val;
    }

    private function normalizeTime(mixed $timeStr): ?string
    {
        $clean = str_replace('.', ':', trim((string) $timeStr));

        if (preg_match('/^(\d{1,2})$/', $clean, $m)) {
            return sprintf('%02d:00:00', (int) $m[1]);
        }

        if (preg_match('/^(\d{1,2}):(\d{1,2})$/', $clean, $m)) {
            return sprintf('%02d:%02d:00', (int) $m[1], (int) str_pad($m[2], 2, '0'));
        }

        if (preg_match('/^(\d{1,2}):(\d{1,2}):(\d{1,2})$/', $clean, $m)) {
            return sprintf('%02d:%02d:00', (int) $m[1], (int) $m[2]);
        }

        return null;
    }

    private function syncLecturer(mixed $nik, mixed $dosenNama, array $validProdiIds, ?int $dosenRoleId, $now): string
    {
        $userId = null;
        if ($nik) {
            $userId = trim((string) $nik);
        }

        if (! $userId || strtolower($userId) === 'team teaching' || strlen($userId) > 10) {
            $teamName = 'Team Teaching';
            if ($dosenNama) {
                $teamName = (string) $dosenNama;
            }

            User::updateOrInsert(
                ['id' => 'DOSEN_TEAM'],
                [
                    'study_program_id' => '00',
                    'name' => $teamName,
                    'email' => 'teamteaching@maranatha.ac.id',
                    'password' => Hash::make('DOSEN_TEAMDOSEN_TEAM'),
                    'is_active' => true,
                    'status' => 'active',
                    'email_verified_at' => $now,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );

            return 'DOSEN_TEAM';
        }

        $prefixProdi = substr($userId, 0, 2);
        if (in_array($prefixProdi, $validProdiIds, true)) {
            $prodiId = $prefixProdi;
        } else {
            $prodiId = '00';
        }

        $lecturerName = "Dosen {$userId}";
        if ($dosenNama) {
            $lecturerName = (string) $dosenNama;
        }

        User::updateOrInsert(
            ['id' => $userId],
            [
                'study_program_id' => $prodiId,
                'name' => $lecturerName,
                'email' => "{$userId}@maranatha.ac.id",
                'password' => Hash::make($userId . $userId),
                'is_active' => true,
                'status' => 'active',
                'email_verified_at' => $now,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        if ($dosenRoleId) {
            UserRole::updateOrInsert([
                'user_id' => $userId,
                'role_id' => $dosenRoleId,
                'period_id' => $this->period->id,
            ], []);
        }

        return $userId;
    }

    private function resolveMasterCourseName(string $rawTitle, bool $hasBothTypes): string
    {
        $title = trim($rawTitle);
        if (! $hasBothTypes) {
            return $title;
        }

        if (preg_match('/^(.*?)\s*(\(Gabung\b.*\))$/iu', $title, $m)) {
            $cleanMain = trim((string) preg_replace('/\s*\((Teori|Praktikum)\)/iu', '', $m[1]));
            $cleaned = trim("{$cleanMain} {$m[2]}");
        } else {
            $cleaned = trim((string) preg_replace('/\s*\((Teori|Praktikum)\)/iu', '', $title));
        }

        if ($cleaned !== '') {
            return $cleaned;
        }

        return $title;
    }
}
