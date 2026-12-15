<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVisitorApproved
{
    public static function checkAccess(Request $request, ?User $user): ?RedirectResponse
    {
        if (! $user) {
            return redirect()->route('login');
        }

        if ($user->isInternal()) {
            return null;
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
