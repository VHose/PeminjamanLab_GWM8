<?php

namespace App\Http\Controllers;

use App\Http\Requests\CopyPeriodRolesRequest;
use App\Http\Requests\UploadStaffRequest;
use App\Models\ActivityLog;
use App\Models\Period;
use App\Models\Role;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PeriodRoleController extends Controller
{
    public function copy(CopyPeriodRolesRequest $request): RedirectResponse
    {
        $fromId = $request->input('from_period_id');
        $toId = $request->input('to_period_id');

        $fromPeriod = Period::findOrFail($fromId);
        $toPeriod = Period::findOrFail($toId);

        $sourceRoles = UserRole::where('period_id', $fromId)->get();
        $copiedCount = 0;

        foreach ($sourceRoles as $sr) {
            $exists = UserRole::where([
                'user_id' => $sr->user_id,
                'role_id' => $sr->role_id,
                'period_id' => $toId,
            ])->exists();

            if (! $exists) {
                UserRole::create([
                    'user_id' => $sr->user_id,
                    'role_id' => $sr->role_id,
                    'period_id' => $toId,
                ]);
                $copiedCount++;
            }
        }

        ActivityLog::record(
            $request->user()->id,
            'copy_roles',
            'user_role',
            (string) $toId,
            "Menyalin {$copiedCount} penugasan peran dari periode {$fromPeriod->name} ke {$toPeriod->name}.",
            $request->ip()
        );

        return redirect()->route('admin.period-roles.index', ['period_id' => $toId])
            ->with('success', "Berhasil menyalin {$copiedCount} peran staf dari periode {$fromPeriod->name}.");
    }

    public function upload(UploadStaffRequest $request): RedirectResponse
    {
        $period = Period::findOrFail($request->input('period_id'));
        $lines = $this->extractStaffLines($request);

        $rolesByName = Role::all()->keyBy(function ($r) {
            return strtolower($r->name);
        });
        $prodiIds = StudyProgram::pluck('id')->all();

        $processedCount = DB::transaction(function () use ($lines, $period, $rolesByName, $prodiIds) {
            $count = 0;

            foreach ($lines as $rawLine) {
                $line = trim($rawLine);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }

                $cols = array_map('trim', str_getcsv($line));
                if (count($cols) < 3) {
                    continue;
                }

                $nik = $cols[0];
                $name = $cols[1];
                $email = $cols[2];
                $roleName = 'Staf_Lab';
                if (isset($cols[3]) && $cols[3] !== '') {
                    $roleName = $cols[3];
                }
                $prodiId = $cols[4] ?? null;

                if (strtolower($nik) === 'nik' || strtolower($nik) === 'id') {
                    continue;
                }

                $roleKey = strtolower(str_replace(' ', '_', $roleName));
                $role = $rolesByName->get($roleKey);
                if (! $role) {
                    $role = $rolesByName->get('staf_lab');
                }
                if (! $role) {
                    continue;
                }

                if (! $prodiId) {
                    $prefix = substr($nik, 0, 2);
                    if (in_array($prefix, $prodiIds, true)) {
                        $prodiId = $prefix;
                    } else {
                        $prodiId = '00';
                    }
                }

                $this->upsertUserAndAssignRole($nik, $name, $email, $prodiId, $role, $period);
                $count++;
            }

            return $count;
        });

        ActivityLog::record(
            $request->user()->id,
            'upload_staff',
            'user_role',
            (string) $period->id,
            "Mengunggah {$processedCount} daftar staf untuk periode {$period->name}.",
            $request->ip()
        );

        return redirect()->route('admin.period-roles.index', ['period_id' => $period->id])
            ->with('success', "Berhasil memproses {$processedCount} data staf untuk periode {$period->name}.");
    }

    private function extractStaffLines(UploadStaffRequest $request): array
    {
        $rawContent = null;
        if ($request->hasFile('staff_file')) {
            $rawContent = (string) file_get_contents($request->file('staff_file')->getRealPath());
        } elseif ($request->filled('staff_text')) {
            $rawContent = (string) $request->input('staff_text');
        }

        if ($rawContent === null) {
            return [];
        }

        $splitLines = preg_split("/\r\n|\n|\r/", $rawContent);
        if ($splitLines === false) {
            return [];
        }

        return $splitLines;
    }

    private function upsertUserAndAssignRole(
        string $nik,
        string $name,
        string $email,
        string $prodiId,
        Role $role,
        Period $period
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
                'email_verified_at' => now(),
            ]);
        } else {
            $resolvedProdiId = $user->study_program_id;
            if ($prodiId !== '') {
                $resolvedProdiId = $prodiId;
            }

            $user->update([
                'name' => $name,
                'email' => $email,
                'study_program_id' => $resolvedProdiId,
            ]);
        }

        UserRole::firstOrCreate([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'period_id' => $period->id,
        ]);
    }

    private function defaultPasswordForRole(?Role $role, string $userId): string
    {
        if ($role && strtolower($role->name) === 'dosen') {
            return $userId . $userId;
        }

        return Str::random(32);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'period_id' => ['required', 'exists:period,id'],
            'user_id' => ['required', 'string', 'max:10'],
            'name' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:70'],
            'role_id' => ['required', 'exists:role,id'],
            'study_program_id' => ['nullable', 'exists:study_program,id'],
        ]);

        $user = User::find($validated['user_id']);
        if (! $user) {
            $assignedRole = Role::find($validated['role_id']);
            $rawPassword = $this->defaultPasswordForRole($assignedRole, $validated['user_id']);

            $user = User::create([
                'id' => $validated['user_id'],
                'name' => $validated['name'] ?? $validated['user_id'],
                'email' => $validated['email'] ?? ($validated['user_id'] . '@maranatha.ac.id'),
                'study_program_id' => $validated['study_program_id'] ?? '00',
                'password' => Hash::make($rawPassword),
                'is_active' => true,
                'status' => 'active',
                'email_verified_at' => now(),
            ]);
        }

        UserRole::firstOrCreate([
            'user_id' => $user->id,
            'role_id' => $validated['role_id'],
            'period_id' => $validated['period_id'],
        ]);

        ActivityLog::record(
            $request->user()->id,
            'assign_role',
            'user_role',
            (string) $validated['period_id'],
            "Menugaskan role kepada {$user->id} di periode {$validated['period_id']}.",
            $request->ip()
        );

        return back()->with('success', 'Peran berhasil ditambahkan.');
    }

    public function updateUserRoles(Request $request, int $periodId, string $userId): RedirectResponse
    {
        $validated = $request->validate([
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['exists:role,id'],
        ]);

        $roleIds = $validated['role_ids'] ?? [];

        UserRole::where('period_id', $periodId)
            ->where('user_id', $userId)
            ->whereNotIn('role_id', $roleIds)
            ->delete();

        foreach ($roleIds as $rId) {
            UserRole::firstOrCreate([
                'period_id' => $periodId,
                'user_id' => $userId,
                'role_id' => $rId,
            ]);
        }
        User::flushRoleCache();

        $user = User::find($userId);
        ActivityLog::record(
            $request->user()->id,
            'update_roles',
            'user_role',
            (string) $periodId,
            "Memperbarui peran pengguna {$user?->name} ({$userId}) pada periode {$periodId}.",
            $request->ip()
        );

        return back()->with('success', "Peran untuk {$user?->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, int $periodId, string $userId, int $roleId): RedirectResponse
    {
        UserRole::where([
            'period_id' => $periodId,
            'user_id' => $userId,
            'role_id' => $roleId,
        ])->delete();
        User::flushRoleCache();

        ActivityLog::record(
            $request->user()->id,
            'remove_role',
            'user_role',
            (string) $periodId,
            "Menghapus peran role_id {$roleId} dari user {$userId} pada periode {$periodId}.",
            $request->ip()
        );

        return back()->with('success', 'Peran staf berhasil dihapus dari periode.');
    }
}
