<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\FormatsBookingDetails;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingApprovedByKaprodiNotification extends Notification implements ShouldQueue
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
        $message = (new MailMessage)
            ->subject('Peminjaman Telah Disetujui Kaprodi - Menunggu Persetujuan Kalab #' . $this->booking->id)
            ->greeting('Yth. Kepala Laboratorium,')
            ->line('Pengajuan peminjaman laboratorium telah disetujui oleh Kepala Program Studi dan menunggu persetujuan Anda:')
            ->line('Peminjam: ' . $this->booking->requester_name)
            ->line('Tujuan: ' . $this->booking->purpose)
            ->line('Daftar Ruangan & Waktu:');

        foreach ($this->booking->details as $detail) {
            $message->line("- {$detail->room->code} ({$this->formatBookingDetailTime($detail)})");
        }

        return $message->action('Tinjau Pengajuan', url(route('approvals.index')));
    }
}
