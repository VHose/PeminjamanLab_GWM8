<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    private function expireVisitorSession(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        User::purgeExpiredUnverifiedVisitors();

        return redirect()->route('register')->with(
            'error',
            'Masa verifikasi email (24 jam) telah berakhir dan pendaftaran akun dibatalkan otomatis. Silakan daftar kembali.'
        );
    }

    public function notice(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user && $user->isExpiredUnverifiedVisitor()) {
            return $this->expireVisitorSession($request);
        }

        if ($user && $user->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        return view('auth.verify-email');
    }

    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::find($id);
        if (! $user) {
            return redirect()->route('register')->with(
                'error',
                'Tautan verifikasi tidak berlaku karena pendaftaran sudah melewati batas waktu 24 jam. Silakan daftar kembali.'
            );
        }

        if (! hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
            abort(403, 'Tautan verifikasi tidak sah atau telah kedaluwarsa.');
        }

        if ($user->isExpiredUnverifiedVisitor()) {
            if ((string) Auth::id() === (string) $user->id) {
                return $this->expireVisitorSession($request);
            }

            User::purgeExpiredUnverifiedVisitors();

            return redirect()->route('register')->with(
                'error',
                'Masa verifikasi email (24 jam) telah berakhir dan pendaftaran akun dibatalkan otomatis. Silakan daftar kembali.'
            );
        }

        if ($user->hasVerifiedEmail()) {
            if (Auth::check()) {
                return redirect()->route('home')->with('info', 'Alamat email Anda sudah terverifikasi.');
            }
            return redirect()->route('login')->with('info', 'Alamat email Anda sudah terverifikasi. Silakan masuk.');
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        $msg = 'Email Anda berhasil diverifikasi! Akun Anda sedang menunggu persetujuan dari Kepala Lab / Staf Lab sebelum dapat mengajukan peminjaman.';

        if (Auth::check()) {
            return redirect()->route('home')->with('success', $msg);
        }

        return redirect()->route('login')->with('success', $msg . ' Silakan masuk untuk memantau status akun Anda.');
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user && $user->isExpiredUnverifiedVisitor()) {
            return $this->expireVisitorSession($request);
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    }
}
