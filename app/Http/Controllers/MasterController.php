<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\Period;
use App\Models\Room;
use App\Models\StudyProgram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterController extends Controller
{
    private const CONFIG = [
        'study-programs' => [
            'model' => StudyProgram::class,
            'label' => 'Program Studi',
            'pk_field' => 'id',
            'pk_label' => 'Kode Prodi',
        ],
        'rooms' => [
            'model' => Room::class,
            'label' => 'Ruangan Lab',
            'pk_field' => 'id',
            'pk_label' => 'Kode Ruang (ADV1, PROG1, dst)',
        ],
        'courses' => [
            'model' => Course::class,
            'label' => 'Mata Kuliah',
            'pk_field' => 'id',
            'pk_label' => 'Kode MK',
        ],
    ];

    public function index(string $type = 'rooms', Request $request): View
    {
        $config = $this->config($type);
        $activeTab = $type;
        $search = $request->input('search');
        $prodiFilter = $request->input('study_program_id');
        $configs = self::CONFIG;

        $roomsQuery = Room::query();
        $coursesQuery = Course::with('studyProgram');
        $studyProgramsQuery = StudyProgram::query();

        if ($search) {
            if ($type === 'rooms') {
                $roomsQuery->where(fn ($q) => $q->where('id', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            } elseif ($type === 'courses') {
                $coursesQuery->where(function ($q) use ($search) {
                    $q->where('id', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhereHas('studyProgram', fn ($sp) => $sp->where('name', 'like', "%{$search}%"));
                });
            } elseif ($type === 'study-programs') {
                $studyProgramsQuery->where(fn ($q) => $q->where('id', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            }
        }

        $rooms = $roomsQuery->orderBy('id')->get();
        $courses = $coursesQuery->orderBy('id')->get();
        $studyPrograms = $studyProgramsQuery->orderBy('id')->get();
        $activeStudyPrograms = StudyProgram::where('is_active', true)->orderBy('id')->get();

        return view('master.index', compact(
            'type',
            'activeTab',
            'config',
            'configs',
            'rooms',
            'courses',
            'studyPrograms',
            'activeStudyPrograms',
            'prodiFilter',
            'search'
        ));
    }

    public function create(string $type): View
    {
        $config = $this->config($type);
        $studyPrograms = StudyProgram::where('is_active', true)->orderBy('id')->get();

        return view('master.create', compact('type', 'config', 'studyPrograms'));
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $config = $this->config($type);

        $rules = match ($type) {
            'study-programs' => [
                'id' => ['required', 'string', 'max:5', 'unique:study_program,id'],
                'name' => ['required', 'string', 'max:50', 'unique:study_program,name'],
                'color_hex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'is_active' => ['nullable', 'boolean'],
            ],
            'rooms' => [
                'id' => ['required', 'string', 'max:8', 'unique:room,id'],
                'name' => ['required', 'string', 'max:25'],
                'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
                'is_active' => ['nullable', 'boolean'],
            ],
            'courses' => [
                'id' => ['required', 'string', 'max:12', 'unique:course,id'],
                'study_program_id' => ['required', 'exists:study_program,id'],
                'name' => ['required', 'string', 'max:80'],
                'is_active' => ['nullable', 'boolean'],
            ],
        };

        $validated = $request->validate($rules);
        $validated['is_active'] = $request->boolean('is_active', true);

        $record = $config['model']::create($validated);

        ActivityLog::record(
            $request->user()->id,
            'create',
            $record->getTable(),
            (string) $record->id,
            "Menambahkan master data {$config['label']}: {$record->id} - {$record->name}.",
            $request->ip()
        );

        return redirect()->route('master.index', $type)->with('success', "Data {$config['label']} berhasil ditambahkan.");
    }

    public function edit(string $type, string $id): View
    {
        $config = $this->config($type);
        $record = $config['model']::findOrFail($id);
        $studyPrograms = StudyProgram::where('is_active', true)->orderBy('id')->get();

        return view('master.edit', compact('type', 'config', 'record', 'studyPrograms'));
    }

    public function update(Request $request, string $type, string $id): RedirectResponse
    {
        $config = $this->config($type);
        $record = $config['model']::findOrFail($id);

        $rules = match ($type) {
            'study-programs' => [
                'name' => ['required', 'string', 'max:50', Rule::unique('study_program', 'name')->ignore($record->id, 'id')],
                'color_hex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'is_active' => ['nullable', 'boolean'],
            ],
            'rooms' => [
                'name' => ['required', 'string', 'max:25'],
                'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
                'is_active' => ['nullable', 'boolean'],
            ],
            'courses' => [
                'study_program_id' => ['required', 'exists:study_program,id'],
                'name' => ['required', 'string', 'max:60'],
                'is_active' => ['nullable', 'boolean'],
            ],
        };

        $validated = $request->validate($rules);
        $validated['is_active'] = $request->boolean('is_active', true);

        $record->update($validated);

        ActivityLog::record(
            $request->user()->id,
            'update',
            $record->getTable(),
            (string) $record->id,
            "Memperbarui master data {$config['label']}: {$record->id}.",
            $request->ip()
        );

        return redirect()->route('master.index', $type)->with('success', "Data {$config['label']} berhasil diperbarui.");
    }

    public function destroy(Request $request, string $type, string $id): RedirectResponse
    {
        $config = $this->config($type);
        $record = $config['model']::findOrFail($id);

        $record->update(['is_active' => false]);

        ActivityLog::record(
            $request->user()->id,
            'deactivate',
            $record->getTable(),
            (string) $record->id,
            "Menonaktifkan master data {$config['label']}: {$record->id}.",
            $request->ip()
        );

        return back()->with('success', "Data {$config['label']} berhasil dinonaktifkan.");
    }

    public function toggle(Request $request, string $type, string $id): RedirectResponse
    {
        $config = $this->config($type);
        $record = $config['model']::findOrFail($id);

        $record->update(['is_active' => ! $record->is_active]);

        $statusStr = $record->is_active ? 'mengaktifkan' : 'menonaktifkan';

        ActivityLog::record(
            $request->user()->id,
            'toggle_active',
            $record->getTable(),
            (string) $record->id,
            "Tindakan {$statusStr} master data {$config['label']}: {$record->id}.",
            $request->ip()
        );

        return back()->with('success', "Status aktif data {$config['label']} berhasil diubah.");
    }

    private function config(string $type): array
    {
        abort_unless(isset(self::CONFIG[$type]), 404);

        return self::CONFIG[$type];
    }
}
