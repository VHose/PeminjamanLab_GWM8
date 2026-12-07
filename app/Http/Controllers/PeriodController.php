<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Period;
use App\Models\Role;
use App\Models\UserRole;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PeriodController extends Controller
{
    public function index(): View
    {
        $periods = Period::withCount('holidays')->withCount('schedules')->orderByDesc('start_date')->get();

        return view('admin.periods.index', compact('periods'));
    }

    public function create(): View
    {
        return view('admin.periods.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePeriodData($request);
        $isActive = $request->boolean('is_active');
        $sourcePeriodId = $this->findRoleSourcePeriodId();
        $copiedRoles = 0;

        DB::transaction(function () use ($data, $isActive, $request, $sourcePeriodId, &$copiedRoles) {
            if ($isActive) {
                Period::where('is_active', true)->update(['is_active' => false]);
            }

            $period = Period::create($data + ['is_active' => $isActive]);
            $copiedRoles = $this->syncInitialRolesFromSource($period, $sourcePeriodId, $request->user()->id);

            ActivityLog::record(
                $request->user()->id,
                'create',
                'period',
                $period->id,
                "Menambahkan periode baru: {$period->name} (menyalin {$copiedRoles} penugasan peran awal).",
                $request->ip()
            );
        });
        Period::flushActiveCache();

        $msg = 'Periode semester berhasil ditambahkan.';
        if ($copiedRoles > 0) {
            $msg .= " {$copiedRoles} peran pengguna awal telah disamakan dari periode sebelumnya.";
        }

        return redirect()->route('admin.periods.index')
            ->with('success', $msg);
    }

    public function edit(Period $period): View
    {
        return view('admin.periods.edit', compact('period'));
    }

    public function update(Request $request, Period $period): RedirectResponse
    {
        $data = $this->validatePeriodData($request, $period);
        $isActive = $request->boolean('is_active');

        if ($period->is_active && ! $isActive) {
            $otherActiveExists = Period::where('is_active', true)->where('id', '!=', $period->id)->exists();
            if (! $otherActiveExists) {
                return back()->withInput()->with('error', 'Tidak dapat menonaktifkan satu-satunya periode aktif. Aktifkan periode lain untuk memindahkan status aktif.');
            }
        }

        $sourcePeriodId = $this->findRoleSourcePeriodId($period->id);
        $copiedRoles = 0;

        DB::transaction(function () use ($period, $data, $isActive, $request, $sourcePeriodId, &$copiedRoles) {
            $wasActive = (bool) $period->is_active;

            if ($isActive && ! $wasActive) {
                Period::where('id', '!=', $period->id)->update(['is_active' => false]);
            }

            $period->update($data + ['is_active' => $isActive]);
            $period->generateScheduleSessions();

            if ($isActive) {
                $copiedRoles = $this->syncMissingRolesWhenActivating($period, $sourcePeriodId, $request->user()->id);
            }

            ActivityLog::record(
                $request->user()->id,
                'update',
                'period',
                $period->id,
                "Memperbarui periode: {$period->name}." . ($copiedRoles > 0 ? " Menyalin {$copiedRoles} peran awal." : ''),
                $request->ip()
            );
        });
        Period::flushActiveCache();

        $msg = 'Periode semester berhasil diperbarui.';
        if ($copiedRoles > 0) {
            $msg .= " {$copiedRoles} peran pengguna awal disamakan otomatis dari periode sebelumnya.";
        }

        return redirect()->route('admin.periods.index')
            ->with('success', $msg);
    }

    public function toggleActive(Request $request, Period $period): RedirectResponse
    {
        if ($period->is_active) {
            $otherActiveExists = Period::where('is_active', true)->where('id', '!=', $period->id)->exists();
            if (! $otherActiveExists) {
                return back()->with('error', 'Tidak dapat menonaktifkan satu-satunya periode aktif. Klik Aktifkan pada periode lain untuk berpindah periode.');
            }
        }

        $sourcePeriodId = $this->findRoleSourcePeriodId($period->id);
        $copiedRoles = 0;

        DB::transaction(function () use ($period, $request, $sourcePeriodId, &$copiedRoles) {
            if (! $period->is_active) {
                Period::where('id', '!=', $period->id)->update(['is_active' => false]);
                $period->update(['is_active' => true]);
                $copiedRoles = $this->syncMissingRolesWhenActivating($period, $sourcePeriodId, $request->user()->id);
                $actionNote = "Mengaktifkan periode: {$period->name}." . ($copiedRoles > 0 ? " Menyalin {$copiedRoles} peran awal." : '');
            } else {
                $period->update(['is_active' => false]);
                $actionNote = "Menonaktifkan periode: {$period->name}.";
            }

            ActivityLog::record(
                $request->user()->id,
                'toggle_active',
                'period',
                $period->id,
                $actionNote,
                $request->ip()
            );
        });
        Period::flushActiveCache();

        $msg = 'Status aktif periode berhasil diperbarui.';
        if ($copiedRoles > 0) {
            $msg .= " {$copiedRoles} peran pengguna awal disamakan otomatis dari periode sebelumnya.";
        }

        return back()->with('success', $msg);
    }

    public function destroy(Request $request, Period $period): RedirectResponse
    {
        $otherActiveExists = Period::where('is_active', true)->where('id', '!=', $period->id)->exists();
        if (! $otherActiveExists) {
            return back()->with('error', 'Tidak dapat menonaktifkan satu-satunya periode aktif. Klik Aktifkan pada periode lain untuk memindahkan status aktif.');
        }

        $period->update(['is_active' => false]);
        Period::flushActiveCache();

        ActivityLog::record(
            $request->user()->id,
            'deactivate',
            'period',
            $period->id,
            "Menonaktifkan periode: {$period->name}.",
            $request->ip()
        );

        return back()->with('success', "Periode {$period->name} dinonaktifkan.");
    }

    private function validatePeriodData(Request $request, ?Period $period = null): array
    {
        $nameRule = Rule::unique('period', 'name');
        if ($period) {
            $nameRule->ignore($period->id);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:20', $nameRule],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'uts_start' => ['nullable', 'date'],
            'uts_end' => ['nullable', 'date', 'required_with:uts_start', 'after_or_equal:uts_start'],
            'uas_start' => ['nullable', 'date'],
            'uas_end' => ['nullable', 'date', 'required_with:uas_start', 'after_or_equal:uas_start'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama periode wajib diisi (contoh: 2026/2027 Ganjil).',
            'name.unique' => 'Nama periode sudah digunakan.',
            'start_date.required' => 'Tanggal mulai periode wajib diisi.',
            'end_date.required' => 'Tanggal akhir periode wajib diisi.',
            'end_date.after' => 'Tanggal akhir periode harus setelah tanggal mulai.',
        ]);

        $errors = [];
        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'];

        if (Carbon::parse($startDate)->dayOfWeekIso !== 1) {
            $errors['start_date'] = 'Tanggal mulai periode (start_date) wajib jatuh pada hari Senin.';
        }

        if (! empty($validated['uts_start']) && ($validated['uts_start'] < $startDate || $validated['uts_start'] > $endDate)) {
            $errors['uts_start'] = 'Tanggal mulai UTS harus berada di dalam rentang periode.';
        }
        if (! empty($validated['uts_end']) && ($validated['uts_end'] < $startDate || $validated['uts_end'] > $endDate)) {
            $errors['uts_end'] = 'Tanggal selesai UTS harus berada di dalam rentang periode.';
        }
        if (! empty($validated['uas_start']) && ($validated['uas_start'] < $startDate || $validated['uas_start'] > $endDate)) {
            $errors['uas_start'] = 'Tanggal mulai UAS harus berada di dalam rentang periode.';
        }
        if (! empty($validated['uas_end']) && ($validated['uas_end'] < $startDate || $validated['uas_end'] > $endDate)) {
            $errors['uas_end'] = 'Tanggal selesai UAS harus berada di dalam rentang periode.';
        }
        if (! empty($validated['uts_end']) && ! empty($validated['uas_start']) && $validated['uas_start'] <= $validated['uts_end']) {
            $errors['uas_start'] = 'Rentang UAS harus dimulai setelah rentang UTS selesai.';
        }

        if (! empty($errors)) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        return $validated;
    }

    private function findRoleSourcePeriodId(?int $excludePeriodId = null): ?int
    {
        $activeWithRoles = Period::where('is_active', true)
            ->when($excludePeriodId !== null, fn ($q) => $q->where('id', '!=', $excludePeriodId))
            ->whereHas('userRoles')
            ->value('id');

        if ($activeWithRoles !== null) {
            return (int) $activeWithRoles;
        }

        $latestAdminPeriod = UserRole::query()
            ->whereNotNull('period_id')
            ->when($excludePeriodId !== null, fn ($q) => $q->where('period_id', '!=', $excludePeriodId))
            ->whereHas('role', fn ($r) => $r->where('name', 'Admin'))
            ->orderByDesc('period_id')
            ->value('period_id');

        if ($latestAdminPeriod !== null) {
            return (int) $latestAdminPeriod;
        }

        $latestAnyPeriod = UserRole::query()
            ->whereNotNull('period_id')
            ->when($excludePeriodId !== null, fn ($q) => $q->where('period_id', '!=', $excludePeriodId))
            ->orderByDesc('period_id')
            ->value('period_id');

        return $latestAnyPeriod !== null ? (int) $latestAnyPeriod : null;
    }

    private function syncMissingRolesWhenActivating(Period $targetPeriod, ?int $sourcePeriodId, string $actingUserId): int
    {
        $hasAdminInTarget = UserRole::where('period_id', $targetPeriod->id)
            ->whereHas('role', fn ($r) => $r->where('name', 'Admin'))
            ->exists();

        if ($hasAdminInTarget) {
            return 0;
        }

        return $this->syncInitialRolesFromSource($targetPeriod, $sourcePeriodId, $actingUserId);
    }

    private function syncInitialRolesFromSource(Period $targetPeriod, ?int $sourcePeriodId, string $actingUserId): int
    {
        $copied = 0;

        if ($sourcePeriodId !== null && $sourcePeriodId !== (int) $targetPeriod->id) {
            $sourceRoles = UserRole::where('period_id', $sourcePeriodId)->get();
            foreach ($sourceRoles as $sr) {
                $created = UserRole::firstOrCreate([
                    'user_id' => $sr->user_id,
                    'role_id' => $sr->role_id,
                    'period_id' => $targetPeriod->id,
                ]);
                if ($created->wasRecentlyCreated) {
                    $copied++;
                }
            }
        }

        // Pastikan Admin yang membuat/mengaktifkan periode tidak kehilangan akses Admin pada periode tersebut
        $adminRoleId = Role::where('name', 'Admin')->value('id');
        if ($adminRoleId) {
            $createdAdmin = UserRole::firstOrCreate([
                'user_id' => $actingUserId,
                'role_id' => $adminRoleId,
                'period_id' => $targetPeriod->id,
            ]);
            if ($createdAdmin->wasRecentlyCreated) {
                $copied++;
            }
        }

        return $copied;
    }
}
