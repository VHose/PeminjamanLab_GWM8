<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Period;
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

        DB::transaction(function () use ($data, $isActive, $request) {
            if ($isActive) {
                Period::where('is_active', true)->update(['is_active' => false]);
            }

            $payload = $data;
            $payload['is_active'] = $isActive;
            $period = Period::create($payload);

            ActivityLog::record(
                $request->user()->id,
                'create',
                'period',
                $period->id,
                "Menambahkan periode baru: {$period->name}.",
                $request->ip()
            );
        });
        Period::flushActiveCache();

        return redirect()->route('admin.periods.index')
            ->with('success', 'Periode semester berhasil ditambahkan.');
    }

    public function edit(Period $period): View
    {
        return view('admin.periods.edit', compact('period'));
    }

    public function update(Request $request, Period $period): RedirectResponse
    {
        $data = $this->validatePeriodData($request, $period);
        $isActive = $request->boolean('is_active');

        if ($period->is_active && ! $isActive && ! $this->hasOtherActivePeriod($period)) {
            return back()->withInput()->with('error', 'Tidak dapat menonaktifkan satu-satunya periode aktif. Aktifkan periode lain untuk memindahkan status aktif.');
        }

        DB::transaction(function () use ($period, $data, $isActive, $request) {
            $wasActive = (bool) $period->is_active;

            if ($isActive && ! $wasActive) {
                Period::where('id', '!=', $period->id)->update(['is_active' => false]);
            }

            $payload = $data;
            $payload['is_active'] = $isActive;
            $period->update($payload);
            $period->generateScheduleSessions();

            ActivityLog::record(
                $request->user()->id,
                'update',
                'period',
                $period->id,
                "Memperbarui periode: {$period->name}.",
                $request->ip()
            );
        });
        Period::flushActiveCache();

        return redirect()->route('admin.periods.index')
            ->with('success', 'Periode semester berhasil diperbarui.');
    }

    public function toggleActive(Request $request, Period $period): RedirectResponse
    {
        if ($period->is_active && ! $this->hasOtherActivePeriod($period)) {
            return back()->with('error', 'Tidak dapat menonaktifkan satu-satunya periode aktif. Klik Aktifkan pada periode lain untuk berpindah periode.');
        }

        DB::transaction(function () use ($period, $request) {
            if (! $period->is_active) {
                Period::where('id', '!=', $period->id)->update(['is_active' => false]);
                $period->update(['is_active' => true]);
                $actionNote = "Mengaktifkan periode: {$period->name}.";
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

        return back()->with('success', 'Status aktif periode berhasil diperbarui.');
    }

    public function destroy(Request $request, Period $period): RedirectResponse
    {
        if (! $this->hasOtherActivePeriod($period)) {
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

    private function hasOtherActivePeriod(Period $period): bool
    {
        return Period::where('is_active', true)->where('id', '!=', $period->id)->exists();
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
}
