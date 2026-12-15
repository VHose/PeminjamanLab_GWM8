<?php

namespace App\Http\Controllers;

use App\Models\TemporaryUser;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        TemporaryUser::purgeExpired();

        $normalizedEmail = strtolower(trim((string) $credentials['email']));

        $pendingTemp = TemporaryUser::where('email', $normalizedEmail)->first();
        if ($pendingTemp !== null) {
            if (Hash::check((string) $credentials['password'], $pendingTemp->password)) {
                $request->session()->put('pending_verification_email', $pendingTemp->email);

                return redirect()->route('verification.notice')->with(
                    'warning',
                    'Email Anda belum diverifikasi. Segera cek kotak masuk/spam email Anda — tautan verifikasi hanya berlaku 24 jam sejak pendaftaran.'
                );
            }
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Email atau kata sandi tidak tepat.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function register(): View
    {
        return view('auth.register');
    }

    public function registerStore(Request $request): RedirectResponse
    {
        TemporaryUser::purgeExpired();

        $normalizedEmail = strtolower(trim((string) $request->input('email', '')));
        if ($normalizedEmail !== '') {
            $request->merge(['email' => $normalizedEmail]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'pic_or_instansi' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:15'],
            'email' => ['required', 'email', 'max:70', 'unique:user,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.unique' => 'Alamat email sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        if (TemporaryUser::where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Alamat email ini sudah didaftarkan dan sedang menunggu verifikasi (berlaku 24 jam). Silakan periksa kotak masuk atau folder spam email Anda.',
            ]);
        }

        $ipAddress = (string) ($request->ip() ?? '127.0.0.1');

        $cutoff = now()->subSeconds(TemporaryUser::IP_COOLDOWN_SECONDS)->format('Y-m-d H:i:s.u');
        $hasRecentIpAttempt = TemporaryUser::where('ip_address', $ipAddress)
            ->where('created_at', '>', $cutoff)
            ->exists();

        $pendingIpCount = TemporaryUser::where('ip_address', $ipAddress)->count();

        if ($hasRecentIpAttempt || $pendingIpCount >= TemporaryUser::MAX_PENDING_PER_IP) {
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan pendaftaran dari alamat IP yang sama dalam waktu singkat. Silakan tunggu beberapa saat atau selesaikan verifikasi email sebelumnya.',
            ]);
        }

        $instansi = trim((string) ($data['pic_or_instansi'] ?? ''));
        if ($instansi === '') {
            $instansi = 'Umum / Eksternal';
        }

        $tempUser = TemporaryUser::create([
            'created_at' => TemporaryUser::nextCreatedAt(),
            'name' => $data['name'],
            'pic_or_instansi' => $instansi,
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'ip_address' => $ipAddress,
        ]);

        $tempUser->hitResendCooldown();
        event(new Registered($tempUser));

        $request->session()->put('pending_verification_email', $tempUser->email);

        return redirect()->route('verification.notice')->with(
            'success',
            'Pendaftaran berhasil! Segera cek kotak masuk atau folder spam email Anda. Tautan verifikasi hanya berlaku 24 jam (jika lewat dari itu Anda harus daftar ulang).'
        );
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $status = Password::sendResetLink($request->only('email'));

        if ($status === Password::RESET_LINK_SENT) {
            return back()->with('status', __($status));
        }

        return back()->withErrors(['email' => __($status)]);
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->email]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', __($status));
        }

        return back()->withErrors(['email' => [__($status)]]);
    }
}
