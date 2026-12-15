<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\FormatsBookingDetails;
use App\Support\BookingCalendarGenerator;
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

        if ($this->booking->decision_note) {
            $message->line("Catatan / Alasan: {$this->booking->decision_note}");
        }

        $message->line('Detail per Ruangan:');
        foreach ($this->booking->details as $detail) {
            $dStatus = 'Menunggu';
            if ($detail->status !== null) {
                $dStatus = $detail->status->label();
            }
            $roomName = $this->resolveRoomDisplayName($detail);
            $message->line("- Ruangan {$roomName} ({$this->formatBookingDetailTime($detail)}): {$dStatus}");
        }

        $approvedDetails = BookingCalendarGenerator::approvedDetails($this->booking);
        if ($approvedDetails->isNotEmpty()) {
            $firstApproved = $approvedDetails->first();
            $gcalUrl = BookingCalendarGenerator::googleCalendarUrl($this->booking, $firstApproved);
            $message->line("Tambah ke Google Calendar: {$gcalUrl}");
        }

        return $message->action('Lihat Detail Peminjaman', url(route('bookings.show', $this->booking)));
    }
}
