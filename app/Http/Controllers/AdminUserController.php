<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminResetPasswordRequest;
use App\Http\Requests\StoreAdminUserRequest;
use App\Models\ActivityLog;
use App\Models\Period;
use App\Models\Role;
use App\Models\StudyProgram;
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
        User::purgeExpiredUnverifiedVisitors();

        $canManageUsers = $request->user()->hasRole('Admin', 'Kepala_Lab');

        if (! $canManageUsers) {
            $activeTab = 'visitors';
        } elseif ($request->input('tab') === 'visitors') {
            $activeTab = 'visitors';
        } else {
            $activeTab = 'users';
        }

        $allPeriods = Period::orderByDesc('start_date')->get();
        $activePeriodId = Period::where('is_active', true)->value('id') ?? $allPeriods->first()?->id;
        $selectedPeriodId = $request->query('period_id', $activePeriodId);
        $selectedPeriod = Period::find($selectedPeriodId) ?? $allPeriods->first();
        if ($selectedPeriod) {
            $selectedPeriodId = $selectedPeriod->id;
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
            $users = $this->getFilteredInternalUsers(
                $request,
                $userSearch,
                $selectedPeriodId
            );
        }

        $visitorSearch = null;
        if ($activeTab === 'visitors') {
            $visitorSearch = $search;
        }
        $visitorUsers = $this->getFilteredVisitorUsers($request, $visitorSearch);

        $pendingVisitorBadgeCount = User::where('status', 'pending')
            ->whereNotNull('email_verified_at')
            ->count();

        $allRoles = Role::orderBy('id')->get();
        $studyPrograms = StudyProgram::orderBy('id')->get();

        return view('admin.users.index', compact(
            'canManageUsers',
            'activeTab',
            'users',
            'visitorUsers',
            'pendingVisitorBadgeCount',
            'allPeriods',
            'selectedPeriod',
            'selectedPeriodId',
            'activePeriodId',
            'allRoles',
            'studyPrograms',
            'search',
            'roleFilter',
            'prodiFilter',
            'statusFilter'
        ));
    }

    private function getFilteredInternalUsers(Request $request, ?string $search, ?int $selectedPeriodId)
    {
        $query = User::with(['studyProgram', 'userRoles.role'])
            ->whereNotNull('email_verified_at');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhereHas('studyProgram', function ($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        $roleFilter = $request->query('role_id');
        if ($roleFilter) {
            if ($roleFilter === 'visitor') {
                $query->whereDoesntHave('userRoles', function ($q) use ($selectedPeriodId) {
                    $q->where('period_id', $selectedPeriodId)
                      ->whereHas('role', function ($rq) {
                          $rq->where('name', '!=', 'Visitor');
                      });
                });
            } else {
                $query->whereHas('userRoles', function ($q) use ($selectedPeriodId, $roleFilter) {
                    $q->where('role_id', $roleFilter)
                      ->where(function ($sub) use ($selectedPeriodId) {
                          $sub->where('period_id', $selectedPeriodId)->orWhereNull('period_id');
                      });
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
            ->whereNotNull('email_verified_at')
            ->where(function ($q) {
                $q->whereHas('roles', function ($r) {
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
            $query->where(function ($q) use ($term) {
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
        $activePeriodId = Period::where('is_active', true)->value('id');

        $user = User::create([
            'id' => $data['id'],
            'study_program_id' => $data['study_program_id'] ?? null,
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'is_active' => true,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $roleId = $request->input('role_id');
        if ($roleId && $activePeriodId) {
            UserRole::firstOrCreate([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'period_id' => $activePeriodId,
            ]);
        } elseif ($activePeriodId) {
            $adminRole = Role::where('name', 'Admin')->first();
            if ($adminRole) {
                UserRole::firstOrCreate([
                    'user_id' => $user->id,
                    'role_id' => $adminRole->id,
                    'period_id' => $activePeriodId,
                ]);
            }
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
