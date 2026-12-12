<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Infrastructure\Notifications;

use App\Support\Money\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent when a reservation is cancelled.
 *
 * Queued on the `emails` queue per docs/ARCHITECTURE.md §13.
 */
class ReservationCancelledMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $reservationCode,
        public string $propertyName,
        public string $arrival,
        public string $departure,
        public int $feeMinor,
        public string $currency,
        public ?string $reason = null,
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('email.reservation_cancelled_subject', ['code' => $this->reservationCode]),
        );
    }

    public function content(): Content
    {
        $feeDisplay = (string) Money::ofMinor($this->feeMinor, $this->currency);

        return new Content(
            markdown: 'mail.reservations.cancelled',
            with: [
                'reservationCode' => $this->reservationCode,
                'propertyName' => $this->propertyName,
                'arrival' => $this->arrival,
                'departure' => $this->departure,
                'feeMinor' => $this->feeMinor,
                'feeDisplay' => $feeDisplay,
                'reason' => $this->reason,
            ],
        );
    }
}
