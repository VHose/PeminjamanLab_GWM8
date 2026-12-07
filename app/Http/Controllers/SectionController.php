<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\Period;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\ScheduleSession;
use App\Models\Section;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SectionController extends Controller
{
    public function index(): View
    {
        $allPeriods = Period::orderByDesc('start_date')->get();
        $activePeriodId = Period::activeId() ?? $allPeriods->first()?->id;
        $rooms = Room::where('is_active', true)->orderBy('id')->get();
        $sections = Section::with(['course.studyProgram', 'room', 'lecturer', 'period'])
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();

        return view('sections.index', compact('sections', 'allPeriods', 'activePeriodId', 'rooms'));
    }

    public function create(): View
    {
        return view('sections.create', $this->loadFormOptions());
    }

    public function edit(Section $section): View
    {
        return view('sections.edit', array_merge(
            ['section' => $section],
            $this->loadFormOptions($section)
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $section = Section::query()->create($this->validateData($request));
        if ($section->period) {
            $section->period->generateScheduleSessions();
        }
        ActivityLog::record($request->user()->id, 'create', 'section', (string) $section->id, 'Membuat jadwal kelas baru.', $request->ip());

        return redirect()->route('sections.index')->with('success', 'Jadwal kelas berhasil ditambahkan.');
    }

    public function update(Request $request, Section $section): RedirectResponse
    {
        $section->update($this->validateData($request, $section));
        if ($section->period) {
            $section->period->generateScheduleSessions();
        }
        ActivityLog::record($request->user()->id, 'update', 'section', (string) $section->id, 'Memperbarui jadwal kelas.', $request->ip());

        return redirect()->route('sections.index')->with('success', 'Jadwal kelas berhasil diperbarui.');
    }

    public function toggle(Request $request, Section $section): RedirectResponse
    {
        $courseName = $section->displayCourseName();

        if (! $section->isDeactivated()) {
            DB::transaction(function () use ($section) {
                $section->update(['notes' => Schedule::DEACTIVATED_NOTE]);

                ScheduleSession::where('schedule_id', $section->id)->update([
                    'is_active' => false,
                    'note' => Schedule::DEACTIVATED_NOTE,
                    'updated_at' => now(),
                ]);
            });

            ActivityLog::record(
                $request->user()->id,
                'deactivate',
                'section',
                (string) $section->id,
                "Menonaktifkan jadwal kelas {$courseName} Kelas {$section->class_code}.",
                $request->ip()
            );

            return back()->with('success', "Jadwal kelas {$courseName} ({$section->class_code}) dinonaktifkan.");
        }

        $sessionsToRestore = ScheduleSession::with(['schedule.course', 'schedule.period'])
            ->where('schedule_id', $section->id)
            ->where('note', Schedule::DEACTIVATED_NOTE)
            ->get();

        $holidayByDate = [];
        if ($section->period) {
            foreach ($section->period->holidays()->get() as $h) {
                $cur = $h->start_date->copy();
                while ($cur->lte($h->end_date)) {
                    $holidayNote = 'Hari Libur Akademik';
                    if ($h->note) {
                        $holidayNote = $h->note;
                    }
                    $holidayByDate[$cur->toDateString()] = $holidayNote;
                    $cur->addDay();
                }
            }
        }

        foreach ($sessionsToRestore as $sess) {
            $dateStr = $sess->session_date->toDateString();
            if (isset($holidayByDate[$dateStr])) {
                continue;
            }
            $conflict = $sess->findConflict();
            if ($conflict !== null) {
                return back()->with('error', "Tidak dapat mengaktifkan kembali jadwal kelas {$courseName} ({$dateStr}): {$conflict}");
            }
        }

        DB::transaction(function () use ($section, $sessionsToRestore, $holidayByDate) {
            $section->update(['notes' => null]);

            foreach ($sessionsToRestore as $sess) {
                $dateStr = $sess->session_date->toDateString();
                if (isset($holidayByDate[$dateStr])) {
                    $sess->update([
                        'is_active' => false,
                        'note' => $holidayByDate[$dateStr],
                    ]);
                } else {
                    $sess->update([
                        'is_active' => true,
                        'note' => null,
                    ]);
                }
            }
        });

        if ($section->period) {
            $section->period->generateScheduleSessions();
        }

        ActivityLog::record(
            $request->user()->id,
            'activate',
            'section',
            (string) $section->id,
            "Mengaktifkan kembali jadwal kelas {$courseName} Kelas {$section->class_code}.",
            $request->ip()
        );

        return back()->with('success', "Jadwal kelas {$courseName} ({$section->class_code}) berhasil diaktifkan kembali.");
    }

    public function destroy(Request $request, Section $section): RedirectResponse
    {
        if (! $section->isDeactivated()) {
            return back()->with('error', 'Jadwal kelas aktif harus dinonaktifkan terlebih dahulu sebelum dapat dihapus.');
        }

        $id = (string) $section->id;
        $courseName = $section->displayCourseName();
        $section->delete();
        ActivityLog::record($request->user()->id, 'delete', 'section', $id, "Menghapus permanen jadwal kelas nonaktif {$courseName}.", $request->ip());

        return back()->with('success', 'Jadwal kelas berhasil dihapus permanen.');
    }

    private function loadFormOptions(?Section $section = null): array
    {
        $courses = Course::where('is_active', true)->with('studyProgram')->orderBy('id')->get();
        $rooms = Room::where('is_active', true)->orderBy('id')->get();
        $periods = Period::orderByDesc('is_active')->orderByDesc('start_date')->get();
        $targetPeriodId = Period::activeId();
        if ($section !== null && $section->period_id !== null) {
            $targetPeriodId = $section->period_id;
        }

        $lecturers = User::where('is_active', true)
            ->where(function ($outer) use ($targetPeriodId, $section) {
                $outer->whereHas('userRoles', function ($q) use ($targetPeriodId) {
                    $q->whereHas('role', function ($r) {
                        $r->whereIn('name', ['Dosen', 'Kepala_Prodi', 'Kepala_Lab']);
                    });
                    if ($targetPeriodId) {
                        $q->where('period_id', $targetPeriodId);
                    }
                });

                if ($section && $section->user_id) {
                    $outer->orWhere('id', $section->user_id);
                }
            })
            ->orderBy('name')
            ->get();

        return compact('courses', 'rooms', 'periods', 'lecturers');
    }

    private function validateData(Request $request, ?Section $section = null): array
    {
        $courseRule = Rule::exists('course', 'id')->where(function ($q) use ($section) {
            $q->where('is_active', true);
            if ($section && $section->course_id) {
                $q->orWhere('id', $section->course_id);
            }
        });

        return $request->validate([
            'course_id' => ['required', $courseRule],
            'period_id' => 'required|exists:period,id',
            'room_id' => 'required|exists:room,id',
            'lecturer_nik' => 'required|exists:user,id',
            'class_code' => 'required|string|max:3',
            'day_of_week' => 'required|integer|between:1,5',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'schedule_type' => 'required|integer|in:0,1',
        ]);
    }
}
