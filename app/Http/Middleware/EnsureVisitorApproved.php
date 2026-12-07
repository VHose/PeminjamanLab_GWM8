<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureVisitorApproved
{
    public static function handleExpiredVisitorSession(Request $request, string $message): RedirectResponse
    {
        if (Auth::check()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        User::purgeExpiredUnverifiedVisitors();

        return redirect()->route('register')->with('error', $message);
    }

    public static function checkAccess(Request $request, ?User $user): ?RedirectResponse
    {
        if (! $user) {
            return redirect()->route('login');
        }

        if ($user->isInternal()) {
            return null;
        }

        if (! $user->hasVerifiedEmail()) {
            if ($user->isExpiredUnverifiedVisitor()) {
                return self::handleExpiredVisitorSession(
                    $request,
                    'Masa verifikasi email (24 jam) telah berakhir dan pendaftaran akun Anda dibatalkan otomatis. Silakan daftar kembali.'
                );
            }

            return redirect()->route('verification.notice')->with(
                'warning',
                'Harap verifikasi alamat email Anda terlebih dahulu sebelum mengajukan peminjaman laboratorium.'
            );
        }

        if ($user->status === 'rejected') {
            return redirect()->route('bookings.index')->with(
                'error',
                'Akun pendaftaran Anda tidak disetujui / ditolak oleh pengelola laboratorium. Silakan hubungi Kepala Lab atau Staf Lab.'
            );
        }

        if ($user->status !== 'active' || ! $user->is_active) {
            return redirect()->route('bookings.index')->with(
                'warning',
                'Akun Anda saat ini masih berstatus "Menunggu Persetujuan" dari Kepala Lab / Staf Lab. Anda belum dapat mengajukan peminjaman laboratorium sampai akun Anda disetujui.'
            );
        }

        return null;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $redirect = self::checkAccess($request, $request->user());
        if ($redirect !== null) {
            return $redirect;
        }

        return $next($request);
    }
}
