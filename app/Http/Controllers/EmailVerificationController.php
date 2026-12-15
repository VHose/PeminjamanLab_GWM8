<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\TemporaryUser;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('home');
        }

        TemporaryUser::purgeExpired();
        $pendingEmail = $request->session()->get('pending_verification_email');
        if (! $pendingEmail) {
            return redirect()->route('register');
        }

        $tempUser = TemporaryUser::where('email', $pendingEmail)->first();
        if (! $tempUser) {
            $request->session()->forget('pending_verification_email');
            if (User::where('email', $pendingEmail)->exists()) {
                return redirect()->route('login')->with('info', 'Alamat email Anda sudah terverifikasi. Silakan masuk.');
            }

            return redirect()->route('register')->with(
                'error',
                'Masa verifikasi email (24 jam) telah berakhir dan pendaftaran akun dibatalkan otomatis. Silakan daftar kembali.'
            );
        }

        return view('auth.verify-email', [
            'pendingEmail' => $tempUser->email,
            'expiresAt' => $tempUser->expiresAtCarbon(),
        ]);
    }

    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $tempUser = TemporaryUser::findByVerificationId($id);
        if ($tempUser === null && preg_match('/^[0-9a-f]{40}$/i', $hash)) {
            $tempUser = TemporaryUser::all()->first(
                fn (TemporaryUser $t): bool => hash_equals((string) $hash, sha1($t->getEmailForVerification()))
            );
        }

        if ($tempUser !== null) {
            if (! hash_equals((string) $hash, sha1($tempUser->getEmailForVerification()))) {
                abort(403, 'Tautan verifikasi tidak sah atau telah kedaluwarsa.');
            }

            if ($tempUser->isExpired()) {
                TemporaryUser::purgeExpired();
                $request->session()->forget('pending_verification_email');

                return redirect()->route('register')->with(
                    'error',
                    'Masa verifikasi email (24 jam) telah berakhir dan pendaftaran akun dibatalkan otomatis. Silakan daftar kembali.'
                );
            }

            $verifiedUser = DB::transaction(function () use ($tempUser): ?User {
                if (User::where('email', $tempUser->email)->exists()) {
                    $tempUser->delete();

                    return null;
                }

                $visitorRole = Role::query()->firstOrCreate(['name' => 'Visitor']);

                $user = User::create([
                    'id' => User::generateVisitorId(),
                    'study_program_id' => '00',
                    'name' => $tempUser->name,
                    'pic_or_instansi' => $tempUser->pic_or_instansi,
                    'email' => $tempUser->email,
                    'phone' => $tempUser->phone,
                    'password' => $tempUser->password,
                    'status' => 'pending',
                    'is_active' => false,
                ]);

                UserRole::create([
                    'user_id' => $user->id,
                    'role_id' => $visitorRole->id,
                    'start_date' => null,
                    'end_date' => null,
                ]);

                $tempUser->delete();

                event(new Verified($user));

                return $user;
            });

            $request->session()->forget('pending_verification_email');

            if ($verifiedUser === null) {
                return redirect()->route('login')->with('info', 'Alamat email Anda sudah terverifikasi. Silakan masuk.');
            }

            $msg = 'Email Anda berhasil diverifikasi! Akun Anda telah terdaftar dan sedang menunggu persetujuan dari Kepala Lab / Staf Lab sebelum dapat mengajukan peminjaman.';

            if (Auth::check()) {
                return redirect()->route('home')->with('success', $msg);
            }

            return redirect()->route('login')->with('success', $msg . ' Silakan masuk untuk memantau status akun Anda.');
        }

        $alreadyVerifiedUser = User::all()
            ->first(fn (User $u): bool => hash_equals((string) $hash, sha1((string) $u->email)));

        if ($alreadyVerifiedUser !== null) {
            if (Auth::check()) {
                return redirect()->route('home')->with('info', 'Alamat email Anda sudah terverifikasi.');
            }

            return redirect()->route('login')->with('info', 'Alamat email Anda sudah terverifikasi. Silakan masuk.');
        }

        TemporaryUser::purgeExpired();

        return redirect()->route('register')->with(
            'error',
            'Tautan verifikasi tidak berlaku karena pendaftaran sudah melewati batas waktu 24 jam. Silakan daftar kembali.'
        );
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('home');
        }

        TemporaryUser::purgeExpired();
        $email = strtolower(trim((string) ($request->session()->get('pending_verification_email') ?? $request->input('email', ''))));
        $tempUser = $email !== '' ? TemporaryUser::where('email', $email)->first() : null;

        if (! $tempUser || $tempUser->isExpired()) {
            TemporaryUser::purgeExpired();
            $request->session()->forget('pending_verification_email');

            return redirect()->route('register')->with(
                'error',
                'Masa verifikasi email (24 jam) telah berakhir dan pendaftaran akun dibatalkan otomatis. Silakan daftar kembali.'
            );
        }

        if (! $tempUser->canResendNow()) {
            $waitSeconds = max(1, $tempUser->secondsUntilResend());

            return back()->with('warning', "Harap tunggu {$waitSeconds} detik sebelum mengirim ulang email verifikasi.");
        }

        $tempUser->hitResendCooldown();
        $tempUser->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    }
}
