<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\Period;
use App\Models\Room;
use App\Models\Section;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SectionController extends Controller
{
    public function index(): View
    {
        $allPeriods = Period::orderByDesc('start_date')->get();
        $rooms = Room::where('is_active', true)->orderBy('id')->get();
        $sections = Section::with(['course.studyProgram', 'room', 'lecturer', 'period'])
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();

        return view('sections.index', compact('sections', 'allPeriods', 'rooms'));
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

    public function destroy(Request $request, Section $section): RedirectResponse
    {
        $id = (string) $section->id;
        $section->delete();
        ActivityLog::record($request->user()->id, 'delete', 'section', $id, 'Menghapus jadwal kelas.', $request->ip());

        return back()->with('success', 'Jadwal kelas berhasil dihapus.');
    }

    private function loadFormOptions(?Section $section = null): array
    {
        $courses = Course::where('is_active', true)->with('studyProgram')->orderBy('id')->get();
        $rooms = Room::where('is_active', true)->orderBy('id')->get();
        $periods = Period::orderByDesc('is_active')->orderByDesc('start_date')->get();
        $targetPeriodId = $section?->period_id ?? Period::where('is_active', true)->value('id');

        $lecturers = User::where('is_active', true)
            ->where(function ($outer) use ($targetPeriodId, $section) {
                $outer->whereHas('userRoles', function ($q) use ($targetPeriodId) {
                    $q->whereHas('role', fn ($r) => $r->whereIn('name', ['Dosen', 'Kepala_Prodi', 'Kepala_Lab']));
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
