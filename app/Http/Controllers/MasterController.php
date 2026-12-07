<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\Room;
use App\Models\StudyProgram;
use Illuminate\Database\Eloquent\Model;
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
                $roomsQuery->where(function ($q) use ($search) {
                    $q->where('id', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            } elseif ($type === 'courses') {
                $coursesQuery->where(function ($q) use ($search) {
                    $q->where('id', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhereHas('studyProgram', function ($sp) use ($search) {
                            $sp->where('name', 'like', "%{$search}%");
                        });
                });
            } elseif ($type === 'study-programs') {
                $studyProgramsQuery->where(function ($q) use ($search) {
                    $q->where('id', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            }
        }

        $rooms = $roomsQuery->withCount(['schedules', 'scheduleSessions', 'bookingDetails'])->orderBy('id')->get();
        $courses = $coursesQuery->withCount(['schedules'])->orderBy('id')->get();
        $studyPrograms = $studyProgramsQuery->withCount(['courses', 'users'])->orderBy('id')->get();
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
        $rules = $this->validationRules($type);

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
        $rules = $this->validationRules($type, $record);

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

        $blockedReason = $this->usageReason($type, $record);
        if ($blockedReason !== null) {
            return redirect()->route('master.index', $type)->with('error', $blockedReason);
        }

        $recordName = $record->name;
        $recordTable = $record->getTable();
        $record->delete();

        ActivityLog::record(
            $request->user()->id,
            'delete',
            $recordTable,
            (string) $id,
            "Menghapus permanen master data {$config['label']}: {$id} ({$recordName}).",
            $request->ip()
        );

        return redirect()->route('master.index', $type)->with('success', "Data {$config['label']} berhasil dihapus permanen.");
    }

    public function toggle(Request $request, string $type, string $id): RedirectResponse
    {
        $config = $this->config($type);
        $record = $config['model']::findOrFail($id);

        $record->update(['is_active' => ! $record->is_active]);

        if ($record->is_active) {
            $statusStr = 'mengaktifkan';
        } else {
            $statusStr = 'menonaktifkan';
        }

        ActivityLog::record(
            $request->user()->id,
            'toggle_active',
            $record->getTable(),
            (string) $record->id,
            "Tindakan {$statusStr} master data {$config['label']}: {$record->id}.",
            $request->ip()
        );

        return redirect()->route('master.index', $type)->with('success', "Status aktif data {$config['label']} berhasil diubah.");
    }

    private function validationRules(string $type, ?Model $record = null): array
    {
        if ($type === 'study-programs') {
            $nameUniqueRule = Rule::unique('study_program', 'name');
            if ($record !== null) {
                $nameUniqueRule = $nameUniqueRule->ignore($record->id, 'id');
            }

            $rules = [
                'name' => ['required', 'string', 'max:50', $nameUniqueRule],
                'color_hex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                'is_active' => ['nullable', 'boolean'],
            ];

            if ($record === null) {
                $rules['id'] = ['required', 'string', 'max:5', 'unique:study_program,id'];
            }

            return $rules;
        }

        if ($type === 'rooms') {
            $rules = [
                'name' => ['required', 'string', 'max:25'],
                'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
                'is_active' => ['nullable', 'boolean'],
            ];

            if ($record === null) {
                $rules['id'] = ['required', 'string', 'max:8', 'unique:room,id'];
            }

            return $rules;
        }

        $courseNameMax = 'max:60';
        if ($record === null) {
            $courseNameMax = 'max:80';
        }

        $rules = [
            'study_program_id' => ['required', 'exists:study_program,id'],
            'name' => ['required', 'string', $courseNameMax],
            'is_active' => ['nullable', 'boolean'],
        ];

        if ($record === null) {
            $rules['id'] = ['required', 'string', 'max:12', 'unique:course,id'];
        }

        return $rules;
    }

    private function usageReason(string $type, Model $record): ?string
    {
        if ($type === 'rooms') {
            $inUse = $record->schedules()->exists()
                || $record->scheduleSessions()->exists()
                || $record->bookingDetails()->exists();
            if ($inUse) {
                return 'Ruangan tidak dapat dihapus karena sudah pernah digunakan pada jadwal atau peminjaman ruangan.';
            }

            return null;
        }

        if ($type === 'courses') {
            if ($record->schedules()->exists()) {
                return 'Mata kuliah tidak dapat dihapus karena sudah pernah digunakan pada jadwal kelas.';
            }

            return null;
        }

        if ($type === 'study-programs') {
            if ($record->courses()->exists() || $record->users()->exists()) {
                return 'Program studi tidak dapat dihapus karena masih digunakan pada data mata kuliah atau pengguna.';
            }
        }

        return null;
    }

    private function config(string $type): array
    {
        abort_unless(isset(self::CONFIG[$type]), 404);

        return self::CONFIG[$type];
    }
}
