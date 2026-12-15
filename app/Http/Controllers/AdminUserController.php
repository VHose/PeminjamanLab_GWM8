<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminResetPasswordRequest;
use App\Http\Requests\StoreAdminUserRequest;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\StudyProgram;
use App\Models\TemporaryUser;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function index(Request $request): View
    {
        TemporaryUser::purgeExpired();

        $canManageUsers = $request->user()->hasRole('Admin', 'Kepala_Lab');
        $requestedTab = (string) $request->input('tab', '');

        if (! $canManageUsers) {
            $activeTab = 'visitors';
        } elseif ($requestedTab === 'visitors') {
            $activeTab = 'visitors';
        } else {
            $activeTab = 'users';
        }

        $search = $request->query('search');
        $roleFilter = $request->query('role_id');
        $prodiFilter = $request->query('study_program_id');
        $statusFilter = $request->query('is_active');

        $users = collect();
        if ($canManageUsers) {
            $userSearch = null;
            if ($activeTab === 'users') {
                $userSearch = $search;
            }
            $users = $this->getFilteredInternalUsers($request, $userSearch);
        }

        $visitorSearch = null;
        if ($activeTab === 'visitors') {
            $visitorSearch = $search;
        }
        $visitorUsers = $this->getFilteredVisitorUsers($request, $visitorSearch);

        $pendingVisitorBadgeCount = User::where('status', 'pending')->count();

        $allRoles = Role::orderBy('id')->get();
        $studyPrograms = StudyProgram::orderBy('id')->get();
        $isCurrentUserAdmin = $request->user()->hasRole('Admin');

        return view('admin.users.index', compact(
            'canManageUsers',
            'activeTab',
            'users',
            'visitorUsers',
            'pendingVisitorBadgeCount',
            'allRoles',
            'studyPrograms',
            'isCurrentUserAdmin',
            'search',
            'roleFilter',
            'prodiFilter',
            'statusFilter'
        ));
    }

    private function getFilteredInternalUsers(Request $request, ?string $search)
    {
        $query = User::with(['studyProgram', 'userRoles.role']);

        if ($search) {
            $query->where(function ($q) use ($search): void {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhereHas('studyProgram', function ($sq) use ($search): void {
                        $sq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $roleFilter = $request->query('role_id');
        if ($roleFilter) {
            if ($roleFilter === 'visitor') {
                $query->whereDoesntHave('userRoles', function ($q): void {
                    $q->activeOn(now())
                        ->whereHas('role', function ($rq): void {
                            $rq->where('name', '!=', 'Visitor');
                        });
                });
            } else {
                $query->whereHas('userRoles', function ($q) use ($roleFilter): void {
                    $q->where('role_id', $roleFilter)->activeOn(now());
                });
            }
        }

        $prodiFilter = $request->query('study_program_id');
        if ($prodiFilter !== null && $prodiFilter !== '') {
            $query->where('study_program_id', $prodiFilter);
        }

        $statusFilter = $request->query('is_active');
        if ($statusFilter !== null && $statusFilter !== '') {
            $query->where('is_active', (bool) $statusFilter);
        }

        return $query->orderBy('name')->get();
    }

    private function getFilteredVisitorUsers(Request $request, ?string $search)
    {
        $query = User::query()
            ->where(function ($q): void {
                $q->whereHas('roles', function ($r): void {
                    $r->where('name', 'Visitor');
                })
                    ->orWhere('id', 'like', 'V%')
                    ->orWhereNotNull('pic_or_instansi');
            });

        $status = $request->input('status');
        if (in_array($status, ['pending', 'active', 'rejected'], true)) {
            $query->where('status', $status);
        }

        if ($search !== null && trim($search) !== '') {
            $term = trim($search);
            $query->where(function ($q) use ($term): void {
                $q->where('id', 'like', "%{$term}%")
                    ->orWhere('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('pic_or_instansi', 'like', "%{$term}%");
            });
        }

        return $query
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'active' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->get();
    }

    public function store(StoreAdminUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $user = User::create([
            'id' => $data['id'],
            'study_program_id' => ! empty($data['study_program_id']) ? $data['study_program_id'] : '00',
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'is_active' => true,
            'status' => 'active',
        ]);

        $roleId = $request->input('role_id');
        if ($roleId) {
            $role = Role::find($roleId);
        } elseif ($request->user()->hasRole('Admin')) {
            $role = Role::where('name', 'Admin')->first();
        } else {
            $role = Role::where('name', 'Visitor')->first();
        }

        if ($role) {
            $requiresDates = UserRole::requiresTenureDates($role->name);
            UserRole::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                ],
                [
                    'start_date' => $requiresDates ? $data['start_date'] : null,
                    'end_date' => $requiresDates ? $data['end_date'] : null,
                ]
            );
        }

        ActivityLog::record(
            $request->user()->id,
            'create',
            'user',
            $user->id,
            "Membuat akun pengguna baru: {$user->id} ({$user->name}).",
            $request->ip()
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Akun pengguna {$user->name} ({$user->id}) berhasil dibuat.");
    }

    public function resetPassword(AdminResetPasswordRequest $request, User $user): RedirectResponse
    {
        $user->forceFill([
            'password' => Hash::make($request->input('password')),
        ])->save();

        ActivityLog::record(
            $request->user()->id,
            'reset_password',
            'user',
            $user->id,
            "Admin mereset kata sandi pengguna {$user->id}.",
            $request->ip()
        );

        return back()->with('success', "Kata sandi pengguna {$user->name} ({$user->id}) berhasil direset.");
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $newActive = ! $user->is_active;
        if ($newActive) {
            $newStatus = 'active';
            $statusStr = 'mengaktifkan';
        } else {
            $newStatus = 'rejected';
            $statusStr = 'menonaktifkan';
        }

        $user->update([
            'is_active' => $newActive,
            'status' => $newStatus,
        ]);

        ActivityLog::record(
            $request->user()->id,
            'toggle_active',
            'user',
            $user->id,
            "Admin {$statusStr} akun pengguna {$user->id}.",
            $request->ip()
        );

        return back()->with('success', "Status aktif pengguna {$user->name} berhasil diubah.");
    }
}
