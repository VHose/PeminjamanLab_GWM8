<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\VisitorAccountApprovedNotification;
use App\Notifications\VisitorAccountRejectedNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class VisitorApprovalController extends Controller
{
    public function index(Request $request): View
    {
        $request->merge(['tab' => 'visitors']);

        return (new AdminUserController())->index($request);
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        if (! $user->hasVerifiedEmail()) {
            return back()->with('error', 'Akun visitor belum memverifikasi email sehingga belum dapat disetujui.');
        }

        $user->update([
            'status' => 'active',
            'is_active' => true,
        ]);

        ActivityLog::record(
            auth()->id(),
            'approve_visitor',
            'user',
            $user->id,
            'Pengelola (' . auth()->user()->name . ") menyetujui akun visitor {$user->name} ({$user->id}).",
            $request->ip()
        );

        try {
            $user->notify(new VisitorAccountApprovedNotification($user));
            User::scheduleQueueWorker();
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim email persetujuan visitor: ' . $e->getMessage());
        }

        return back()->with('success', "Akun visitor {$user->name} ({$user->id}) berhasil disetujui dan diaktifkan.");
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = $request->input('reason');

        $user->update([
            'status' => 'rejected',
            'is_active' => false,
        ]);

        $logMessage = 'Pengelola (' . auth()->user()->name . ") menolak akun visitor {$user->name} ({$user->id}).";
        if ($reason) {
            $logMessage .= " Alasan: {$reason}";
        }

        ActivityLog::record(
            auth()->id(),
            'reject_visitor',
            'user',
            $user->id,
            $logMessage,
            $request->ip()
        );

        try {
            $user->notify(new VisitorAccountRejectedNotification($user, $reason));
            User::scheduleQueueWorker();
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim email penolakan visitor: ' . $e->getMessage());
        }

        return back()->with('success', "Akun visitor {$user->name} ({$user->id}) berhasil ditolak.");
    }
}
