<?php

namespace App\Notifications;

use App\Enums\BookingDetailStatus;
use App\Models\Booking;
use App\Notifications\Concerns\FormatsBookingDetails;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingFinalResultNotification extends Notification implements ShouldQueue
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
        $statusText = 'Selesai';
        if ($this->booking->status !== null) {
            $statusText = $this->booking->status->label();
        }

        $message = (new MailMessage)
            ->subject("Hasil Pengajuan Peminjaman Lab #{$this->booking->id} - {$statusText}")
            ->greeting("Halo {$this->booking->requester_name},")
            ->line("Pengajuan peminjaman laboratorium Anda (ID: #{$this->booking->id}) telah selesai diproses.")
            ->line("Status Keseluruhan: {$statusText}");

        if ($this->booking->notes) {
            $message->line("Catatan / Alasan: {$this->booking->notes}");
        }

        $message->line('Detail per Ruangan:');
        foreach ($this->booking->details as $detail) {
            $dStatus = 'Menunggu';
            if ($detail->status !== null) {
                $dStatus = $detail->status->label();
                if ($detail->status === BookingDetailStatus::REJECTED && $detail->notes) {
                    $dStatus .= " (Alasan: {$detail->notes})";
                }
            }
            $roomName = $this->resolveRoomDisplayName($detail);
            $message->line("- Ruangan {$roomName} ({$this->formatBookingDetailTime($detail)}): {$dStatus}");
        }

        return $message->action('Lihat Detail Peminjaman', url(route('bookings.show', $this->booking)));
    }
}
