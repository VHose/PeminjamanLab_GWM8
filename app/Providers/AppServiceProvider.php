<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Carbon::setLocale('id');
        Paginator::useBootstrapFive();

        \Illuminate\Auth\Notifications\VerifyEmail::createUrlUsing(function ($notifiable) {
            $id = method_exists($notifiable, 'verificationRouteId')
                ? $notifiable->verificationRouteId()
                : $notifiable->getKey();

            return \Illuminate\Support\Facades\URL::temporarySignedRoute(
                'verification.verify',
                Carbon::now()->addHours(\App\Models\TemporaryUser::EXPIRE_HOURS),
                [
                    'id' => $id,
                    'hash' => sha1($notifiable->getEmailForVerification()),
                ]
            );
        });

        \Illuminate\Auth\Notifications\VerifyEmail::toMailUsing(function ($notifiable, $url) {
            return (new \Illuminate\Notifications\Messages\MailMessage)
                ->subject('Verifikasi Alamat Email - Peminjaman Laboratorium')
                ->greeting('Halo, ' . $notifiable->name . '!')
                ->line('Terima kasih telah mendaftar akun di Sistem Peminjaman Laboratorium.')
                ->line('Silakan klik tombol di bawah ini untuk memverifikasi alamat email Anda:')
                ->action('Verifikasi Alamat Email', $url)
                ->line('Penting: Tautan verifikasi ini hanya berlaku selama 24 jam sejak pendaftaran. Jika melewati 24 jam belum diverifikasi, pendaftaran otomatis hangus dan Anda harus mendaftar ulang.')
                ->line('Setelah email diverifikasi, akun Anda akan ditinjau oleh Kepala Lab / Staf Lab untuk disetujui.')
                ->line('Jika Anda tidak merasa mendaftar di sistem kami, silakan abaikan email ini.')
                ->salutation("Salam hormat,\n" . config('app.name'));
        });
    }
}

