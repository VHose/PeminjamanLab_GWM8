<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePeriodHolidayRequest;
use App\Models\ActivityLog;
use App\Models\Period;
use App\Models\PeriodHoliday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PeriodHolidayController extends Controller
{
    public function index(Period $period): View
    {
        $holidays = $period->holidays()->orderBy('start_date')->paginate(15)->withQueryString();

        return view('admin.holidays.index', compact('period', 'holidays'));
    }

    public function store(StorePeriodHolidayRequest $request, Period $period): RedirectResponse
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        if (! $endDate) {
            $endDate = $startDate;
        }
        $note = $request->input('note');

        $holiday = PeriodHoliday::create([
            'period_id' => $period->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'note' => $note,
        ]);

        $affectedSessions = $period->applyHolidayToSessions($holiday->start_date, $holiday->end_date, $note);

        ActivityLog::record(
            $request->user()->id,
            'create',
            'period_holiday',
            "{$period->id}_{$startDate}",
            "Menambahkan hari libur pada periode {$period->name}: {$startDate} s/d {$endDate} ({$note}). {$affectedSessions} sesi kuliah diliburkan otomatis.",
            $request->ip()
        );

        $msg = 'Hari libur berhasil ditambahkan.';
        if ($affectedSessions > 0) {
            $msg .= " {$affectedSessions} sesi kuliah pada rentang tanggal tersebut otomatis ditandai libur.";
        }

        return back()->with('success', $msg);
    }

    public function destroy(Request $request, Period $period, string $startDate): RedirectResponse
    {
        $holiday = PeriodHoliday::where('period_id', $period->id)
            ->whereDate('start_date', $startDate)
            ->firstOrFail();

        $startCarbon = $holiday->start_date->copy();
        $endCarbon = $holiday->end_date->copy();
        $holidayNote = $holiday->note;

        $holiday->delete();

        $restoredSessions = $period->restoreSessionsFromDeletedHoliday($startCarbon, $endCarbon, $holidayNote);

        ActivityLog::record(
            $request->user()->id,
            'delete',
            'period_holiday',
            "{$period->id}_{$startDate}",
            "Menghapus hari libur ({$startDate}) pada periode {$period->name}. {$restoredSessions} sesi kuliah diaktifkan kembali.",
            $request->ip()
        );

        $msg = 'Hari libur berhasil dihapus.';
        if ($restoredSessions > 0) {
            $msg .= " {$restoredSessions} sesi kuliah pada tanggal tersebut diaktifkan kembali.";
        }

        return back()->with('success', $msg);
    }
}
