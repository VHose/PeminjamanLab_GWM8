<?php

namespace App\Notifications;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\Concerns\FormatsBookingDetails;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingSubmittedRequesterNotification extends Notification implements ShouldQueue
{
    use FormatsBookingDetails;
    use Queueable;

    public function __construct(public Booking $booking)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->booking->status === BookingStatus::PENDING_PRODI) {
            $statusText = 'Menunggu Persetujuan Kaprodi (Tahap 1)';
        } elseif ($this->booking->status === BookingStatus::PENDING_LAB) {
            $statusText = 'Menunggu Persetujuan Kepala Lab (Tahap 2)';
        } elseif ($this->booking->status !== null) {
            $statusText = $this->booking->status->label();
        } else {
            $statusText = 'Sedang Diproses';
        }

        $bookingType = 0;
        if ($this->booking->type !== null) {
            $bookingType = (int) $this->booking->type;
        }
        $isReschedule = $bookingType === 1;

        if ($isReschedule) {
            $subject = "Bukti Pengajuan Ubah Jadwal Lab #{$this->booking->id}";
            $intro = 'Pengajuan perubahan jadwal/ruangan laboratorium Anda telah berhasil terkirim ke sistem dan langsung menunggu persetujuan Kepala Lab.';
        } else {
            $subject = "Bukti Pengajuan Peminjaman Lab #{$this->booking->id}";
            $intro = 'Pengajuan peminjaman laboratorium Anda telah berhasil terkirim ke sistem dan saat ini sedang menunggu proses persetujuan.';
        }

        $message = (new MailMessage)
            ->subject($subject)
            ->greeting("Halo {$this->booking->requester_name},")
            ->line($intro)
            ->line('Berikut rincian peminjaman Anda:')
            ->line("• ID Pengajuan: #{$this->booking->id}")
            ->line("• Tujuan Kegiatan: {$this->booking->purpose}")
            ->line("• Status Saat Ini: {$statusText}")
            ->line('• Rincian Ruangan & Waktu:');

        foreach ($this->booking->details as $detail) {
            $roomName = $this->resolveRoomDisplayName($detail);
            $message->line("   - {$roomName} ({$this->formatBookingDetailTime($detail)})");
        }

        return $message
            ->action('Lihat Status Pengajuan', url(route('bookings.show', $this->booking)))
            ->line('Anda akan menerima email pemberitahuan kembali setelah pengajuan ini disetujui atau ditolak.');
    }
}
