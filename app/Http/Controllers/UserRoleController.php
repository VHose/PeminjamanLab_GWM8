<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadStaffRequest;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserRole;
use App\Support\DateFormatter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserRoleController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'string', 'max:10'],
            'name' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:70'],
            'role_id' => ['required', 'exists:role,id'],
            'study_program_id' => ['nullable', 'exists:study_program,id'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ], [
            'user_id.required' => 'NIK / ID pengguna wajib diisi.',
            'role_id.required' => 'Jabatan / peran wajib dipilih.',
            'end_date.after_or_equal' => 'Tanggal selesai menjabat tidak boleh lebih awal dari tanggal mulai.',
        ]);

        $role = Role::findOrFail($validated['role_id']);

        if ($role->name === 'Admin' && ! $request->user()->hasRole('Admin')) {
            abort(403, 'Hanya Admin yang berwenang menetapkan peran Admin.');
        }

        if (UserRole::requiresTenureDates($role->name)) {
            if (empty($validated['start_date']) || empty($validated['end_date'])) {
                throw ValidationException::withMessages([
                    'start_date' => 'Tanggal mulai dan tanggal selesai wajib diisi untuk jabatan ' . str_replace('_', ' ', $role->name) . '.',
                ]);
            }
            $startDate = $validated['start_date'];
            $endDate = $validated['end_date'];
        } else {
            $startDate = null;
            $endDate = null;
        }

        $user = User::find($validated['user_id']);
        if (! $user) {
            $rawPassword = $this->defaultPasswordForRole($role, $validated['user_id']);
            $prodiIds = StudyProgram::pluck('id')->all();
            $prodiId = $this->resolveStudyProgramId(
                $validated['user_id'],
                (string) ($validated['study_program_id'] ?? ''),
                $prodiIds
            );

            $user = User::create([
                'id' => $validated['user_id'],
                'name' => $validated['name'] ?? $validated['user_id'],
                'email' => $validated['email'] ?? (strtolower($validated['user_id']) . '@maranatha.ac.id'),
                'study_program_id' => $prodiId,
                'password' => Hash::make($rawPassword),
                'is_active' => true,
                'status' => 'active',
            ]);
        }

        $userRole = UserRole::updateOrCreate(
            [
                'user_id' => $user->id,
                'role_id' => $role->id,
            ],
            [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]
        );
        User::flushRoleCache();

        $rangeText = $startDate && $endDate
            ? ' (' . DateFormatter::shortDate($startDate) . ' s/d ' . DateFormatter::shortDate($endDate) . ')'
            : '';

        ActivityLog::record(
            $request->user()->id,
            'assign_role',
            'user_role',
            $userRole->getRouteKey(),
            "Menetapkan jabatan {$role->name} kepada {$user->name} ({$user->id}){$rangeText}.",
            $request->ip()
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Jabatan {$role->name} untuk {$user->name} berhasil disimpan.");
    }

    public function update(Request $request, UserRole $userRole): RedirectResponse
    {
        $userRole->loadMissing(['role', 'user']);

        if ($userRole->role?->name === 'Admin') {
            return back()->with('error', 'Peran Admin bersifat permanen dan tidak menggunakan batas tanggal masa jabatan.');
        }

        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ], [
            'start_date.required' => 'Tanggal mulai menjabat wajib diisi.',
            'end_date.required' => 'Tanggal selesai menjabat wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai menjabat tidak boleh lebih awal dari tanggal mulai.',
        ]);

        $userRole->update([
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
        ]);
        User::flushRoleCache();

        $roleLabel = str_replace('_', ' ', (string) ($userRole->role?->name ?? 'Jabatan'));
        $userName = $userRole->user?->name ?? $userRole->user_id;

        ActivityLog::record(
            $request->user()->id,
            'extend_role',
            'user_role',
            $userRole->getRouteKey(),
            "Memperbarui masa jabatan {$roleLabel} untuk {$userName} ({$userRole->user_id}) menjadi " . DateFormatter::shortDate($validated['start_date']) . ' s/d ' . DateFormatter::shortDate($validated['end_date']) . '.',
            $request->ip()
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Masa jabatan {$roleLabel} untuk {$userName} berhasil diperbarui.");
    }

    public function updateUserRoles(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['exists:role,id'],
            'role_dates' => ['nullable', 'array'],
            'role_dates.*.start_date' => ['nullable', 'date'],
            'role_dates.*.end_date' => ['nullable', 'date'],
        ]);

        $requestedRoleIds = array_values(array_unique(array_map('intval', $validated['role_ids'] ?? [])));
        $roleDates = $validated['role_dates'] ?? [];
        $actorIsAdmin = $request->user()->hasRole('Admin');

        $rolesById = Role::all()->keyBy('id');
        $existingByRoleId = $user->userRoles()->get()->keyBy('role_id');

        if (! $actorIsAdmin) {
            $adminRoleId = $rolesById->firstWhere('name', 'Admin')?->id;
            if ($adminRoleId) {
                $hadAdmin = $existingByRoleId->has($adminRoleId);
                $wantsAdmin = in_array($adminRoleId, $requestedRoleIds, true);
                if (! $hadAdmin && $wantsAdmin) {
                    abort(403, 'Hanya Admin yang dapat menetapkan peran Admin.');
                }
                if ($hadAdmin && ! $wantsAdmin) {
                    $requestedRoleIds[] = (int) $adminRoleId;
                }
            }
        }

        $dateErrors = [];
        $preparedAssignments = [];

        foreach ($requestedRoleIds as $rId) {
            $role = $rolesById->get($rId);
            if (! $role) {
                continue;
            }

            if (UserRole::requiresTenureDates($role->name)) {
                $existingRow = $existingByRoleId->get($rId);
                $startDate = $roleDates[$rId]['start_date']
                    ?? $roleDates[(string) $rId]['start_date']
                    ?? $existingRow?->start_date?->toDateString();
                $endDate = $roleDates[$rId]['end_date']
                    ?? $roleDates[(string) $rId]['end_date']
                    ?? $existingRow?->end_date?->toDateString();

                if (empty($startDate) || empty($endDate)) {
                    $dateErrors["role_dates.{$rId}.start_date"] = 'Tanggal mulai dan selesai wajib diisi untuk jabatan ' . str_replace('_', ' ', $role->name) . '.';
                    continue;
                }

                if ($endDate < $startDate) {
                    $dateErrors["role_dates.{$rId}.end_date"] = 'Tanggal selesai untuk ' . str_replace('_', ' ', $role->name) . ' tidak boleh lebih awal dari tanggal mulai.';
                    continue;
                }

                $preparedAssignments[$rId] = [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                ];
            } else {
                $preparedAssignments[$rId] = [
                    'start_date' => null,
                    'end_date' => null,
                ];
            }
        }

        if (! empty($dateErrors)) {
            throw ValidationException::withMessages($dateErrors);
        }

        DB::transaction(function () use ($user, $requestedRoleIds, $preparedAssignments): void {
            if (empty($requestedRoleIds)) {
                UserRole::where('user_id', $user->id)->delete();
            } else {
                UserRole::where('user_id', $user->id)
                    ->whereNotIn('role_id', $requestedRoleIds)
                    ->delete();
            }

            foreach ($preparedAssignments as $rId => $dates) {
                UserRole::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'role_id' => $rId,
                    ],
                    $dates
                );
            }
        });

        User::flushRoleCache();

        ActivityLog::record(
            $request->user()->id,
            'update_roles',
            'user_role',
            $user->id,
            "Memperbarui peran dan masa jabatan pengguna {$user->name} ({$user->id}).",
            $request->ip()
        );

        return back()->with('success', "Peran untuk {$user->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, UserRole $userRole): RedirectResponse
    {
        $userRole->loadMissing(['role', 'user']);

        if ($userRole->role?->name === 'Admin') {
            if (! $request->user()->hasRole('Admin')) {
                abort(403, 'Hanya Admin yang dapat mencabut peran Admin.');
            }
            if ((string) $userRole->user_id === (string) $request->user()->id) {
                return back()->with('error', 'Anda tidak dapat mencabut peran Admin milik Anda sendiri.');
            }
        }

        $roleName = str_replace('_', ' ', (string) ($userRole->role?->name ?? '-'));
        $targetUserId = $userRole->user_id;
        $targetUserName = $userRole->user?->name ?? $targetUserId;
        $recordId = $userRole->getRouteKey();

        $userRole->delete();
        User::flushRoleCache();

        ActivityLog::record(
            $request->user()->id,
            'remove_role',
            'user_role',
            $recordId,
            "Menghapus jabatan {$roleName} dari pengguna {$targetUserName} ({$targetUserId}).",
            $request->ip()
        );

        return back()->with('success', "Jabatan {$roleName} untuk {$targetUserName} berhasil dihapus.");
    }

    public function upload(UploadStaffRequest $request): RedirectResponse
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $actorIsAdmin = $request->user()->hasRole('Admin');

        $rows = $this->extractStaffRows($request);
        $rolesByName = Role::all()->keyBy(fn (Role $r) => strtolower($r->name));
        $prodiIds = StudyProgram::pluck('id')->all();

        $processedCount = DB::transaction(function () use ($rows, $startDate, $endDate, $rolesByName, $prodiIds, $actorIsAdmin): int {
            $count = 0;
            $headerMap = null;
            $ignoreOrgColumns = false;

            foreach ($rows as $cols) {
                if (! is_array($cols)) {
                    continue;
                }

                $normalizedCols = array_map(static fn ($v) => trim((string) ($v ?? '')), $cols);
                if (count(array_filter($normalizedCols, static fn ($v) => $v !== '')) === 0) {
                    continue;
                }

                $firstCell = $normalizedCols[0] ?? '';
                if (str_starts_with($firstCell, '#')) {
                    continue;
                }

                if ($headerMap === null && $this->looksLikeHeaderRow($normalizedCols)) {
                    $headerMap = $this->buildHeaderMap($normalizedCols);
                    $ignoreOrgColumns = isset($headerMap['lab']) || isset($headerMap['jabatan']);
                    continue;
                }

                $nik = $this->pickColumn($normalizedCols, $headerMap, ['nik', 'nrp', 'nik / nrp', 'id', 'user_id'], 0);
                $name = $this->pickColumn($normalizedCols, $headerMap, ['nama', 'nama lengkap', 'name'], 1);

                $email = $this->pickColumnIfPresent($normalizedCols, $headerMap, ['email', 'alamat email'], $ignoreOrgColumns ? null : 2);
                $roleRaw = $this->pickColumnIfPresent($normalizedCols, $headerMap, ['peran', 'role'], $ignoreOrgColumns ? null : 3);
                $prodiId = $this->pickColumnIfPresent($normalizedCols, $headerMap, ['kode prodi', 'kodeprodi', 'kode_prodi', 'prodi', 'study_program_id'], $ignoreOrgColumns ? null : 4);

                if ($nik === '' || $name === '') {
                    continue;
                }

                $lowerNik = strtolower($nik);
                if (in_array($lowerNik, ['nik', 'id', 'nik / nrp', 'nrp'], true)) {
                    continue;
                }

                if ($ignoreOrgColumns) {
                    $email = '';
                    $roleRaw = '';
                    $prodiId = '';
                } elseif ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    // Format NRP, Nama, Lab, Jabatan tanpa baris header
                    $email = '';
                    $roleRaw = '';
                    $prodiId = '';
                }

                if ($email === '') {
                    $email = strtolower($nik) . '@maranatha.ac.id';
                }

                $roleKey = $roleRaw !== '' ? strtolower(str_replace(' ', '_', $roleRaw)) : 'staf_lab';
                $role = $rolesByName->get($roleKey) ?? $rolesByName->get('staf_lab');
                if (! $role) {
                    continue;
                }

                if ($role->name === 'Admin' && ! $actorIsAdmin) {
                    $role = $rolesByName->get('staf_lab');
                    if (! $role) {
                        continue;
                    }
                }

                $resolvedProdiId = $this->resolveStudyProgramId($nik, $prodiId, $prodiIds);

                $this->upsertUserAndAssignRole($nik, $name, $email, $resolvedProdiId, $role, $startDate, $endDate);
                $count++;
            }

            return $count;
        });

        User::flushRoleCache();

        ActivityLog::record(
            $request->user()->id,
            'upload_staff',
            'user_role',
            $request->user()->id,
            "Mengunggah {$processedCount} daftar staf/jabatan berlaku " . DateFormatter::shortDate($startDate) . ' s/d ' . DateFormatter::shortDate($endDate) . '.',
            $request->ip()
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Berhasil memproses {$processedCount} data staf (berlaku " . DateFormatter::shortDate($startDate) . ' s/d ' . DateFormatter::shortDate($endDate) . ').');
    }

    public function downloadTemplate(string $format = 'xlsx'): StreamedResponse
    {
        $headers = ['NIK / NRP', 'Nama Lengkap', 'Email', 'Peran', 'Kode Prodi'];
        $samples = [
            ['2472001', 'Budi Santoso', '2472001@maranatha.ac.id', 'Staf_Lab', '72'],
            ['2473002', 'Siti Aminah', '2473002@maranatha.ac.id', 'Staf_Lab', '73'],
        ];

        if (strtolower($format) === 'csv') {
            return response()->streamDownload(function () use ($headers, $samples): void {
                $out = fopen('php://output', 'wb');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $headers);
                foreach ($samples as $row) {
                    fputcsv($out, $row);
                }
                fclose($out);
            }, 'template_upload_staf_lab.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Staf Lab');

        $colLetters = ['A', 'B', 'C', 'D', 'E'];
        foreach ($headers as $idx => $heading) {
            $cell = $colLetters[$idx] . '1';
            $sheet->setCellValue($cell, $heading);
        }

        $sheet->getStyle('A1:E1')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '0D6EFD'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        foreach ($samples as $rowOffset => $row) {
            $rowNumber = $rowOffset + 2;
            foreach ($row as $colIdx => $val) {
                $cellCoord = $colLetters[$colIdx] . $rowNumber;
                $sheet->setCellValueExplicit($cellCoord, (string) $val, DataType::TYPE_STRING);
            }
        }

        foreach ($colLetters as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, 'template_upload_staf_lab.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function extractStaffRows(UploadStaffRequest $request): array
    {
        if ($request->hasFile('staff_file')) {
            $file = $request->file('staff_file');
            $ext = strtolower((string) $file->getClientOriginalExtension());

            if (in_array($ext, ['xlsx', 'xls'], true)) {
                $sheets = Excel::toArray(new class implements ToArray
                {
                    public function array(array $array): array
                    {
                        return $array;
                    }
                }, $file);

                return $sheets[0] ?? [];
            }

            $rawContent = (string) file_get_contents($file->getRealPath());

            return $this->parseCsvLines($rawContent);
        }

        if ($request->filled('staff_text')) {
            return $this->parseCsvLines((string) $request->input('staff_text'));
        }

        return [];
    }

    private function parseCsvLines(string $rawContent): array
    {
        $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent) ?? $rawContent;
        $lines = preg_split("/\r\n|\n|\r/", $rawContent);
        if ($lines === false) {
            return [];
        }

        $rows = [];
        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_contains($line, "\t")) {
                $cols = explode("\t", $line);
            } elseif (str_contains($line, ';') && ! str_contains($line, ',')) {
                $cols = str_getcsv($line, ';');
            } else {
                $cols = str_getcsv($line);
            }
            $rows[] = array_map('trim', $cols);
        }

        return $rows;
    }

    private function looksLikeHeaderRow(array $cols): bool
    {
        $joined = strtolower(implode('|', $cols));

        return str_contains($joined, 'nik')
            || str_contains($joined, 'nrp')
            || (str_contains($joined, 'nama') && (str_contains($joined, 'email') || str_contains($joined, 'lab') || str_contains($joined, 'jabatan')));
    }

    private function buildHeaderMap(array $cols): array
    {
        $map = [];
        foreach ($cols as $idx => $label) {
            $clean = strtolower(trim($label));
            if ($clean !== '') {
                $map[$clean] = $idx;
            }
        }

        return $map;
    }

    private function pickColumn(array $cols, ?array $headerMap, array $aliases, int $fallbackIndex): string
    {
        if ($headerMap !== null) {
            foreach ($aliases as $alias) {
                if (isset($headerMap[$alias]) && isset($cols[$headerMap[$alias]])) {
                    return trim($cols[$headerMap[$alias]]);
                }
            }
        }

        return trim($cols[$fallbackIndex] ?? '');
    }

    private function pickColumnIfPresent(array $cols, ?array $headerMap, array $aliases, ?int $fallbackIndex): string
    {
        if ($headerMap !== null) {
            foreach ($aliases as $alias) {
                if (isset($headerMap[$alias]) && isset($cols[$headerMap[$alias]])) {
                    return trim($cols[$headerMap[$alias]]);
                }
            }

            return '';
        }

        if ($fallbackIndex === null) {
            return '';
        }

        return trim($cols[$fallbackIndex] ?? '');
    }

    private function resolveStudyProgramId(string $nik, string $explicitProdiId, array $validProdiIds): string
    {
        if ($explicitProdiId !== '' && in_array($explicitProdiId, $validProdiIds, true)) {
            return $explicitProdiId;
        }

        if (preg_match('/^\d{7,}$/', $nik)) {
            $midProdi = substr($nik, 2, 2);
            if (in_array($midProdi, $validProdiIds, true)) {
                return $midProdi;
            }
        }

        $prefix = substr($nik, 0, 2);
        if (in_array($prefix, $validProdiIds, true)) {
            return $prefix;
        }

        return in_array('00', $validProdiIds, true) ? '00' : '';
    }

    private function upsertUserAndAssignRole(
        string $nik,
        string $name,
        string $email,
        string $prodiId,
        Role $role,
        string $startDate,
        string $endDate
    ): void {
        $user = User::find($nik);

        if (! $user) {
            $rawPassword = $this->defaultPasswordForRole($role, $nik);

            $user = User::create([
                'id' => $nik,
                'study_program_id' => $prodiId,
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($rawPassword),
                'is_active' => true,
                'status' => 'active',
            ]);
        } else {
            $resolvedProdiId = $prodiId !== '' ? $prodiId : $user->study_program_id;

            $user->update([
                'name' => $name,
                'email' => $email,
                'study_program_id' => $resolvedProdiId,
            ]);
        }

        $requiresDates = UserRole::requiresTenureDates($role->name);
        UserRole::updateOrCreate(
            [
                'user_id' => $user->id,
                'role_id' => $role->id,
            ],
            [
                'start_date' => $requiresDates ? $startDate : null,
                'end_date' => $requiresDates ? $endDate : null,
            ]
        );
    }

    private function defaultPasswordForRole(?Role $role, string $userId): string
    {
        if ($role && strtolower($role->name) === 'dosen') {
            return $userId . $userId;
        }

        $doubled = $userId . $userId;
        if (strlen($doubled) >= 8) {
            return $doubled;
        }

        return Str::padRight($doubled, 8, '0');
    }
}
