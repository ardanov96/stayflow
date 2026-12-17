<?php

declare(strict_types=1);

namespace App\Modules\Platform\Infrastructure\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Staff onboarding invitation email (task P2-15).
 *
 * Queued on the `emails` queue per docs/ARCHITECTURE.md §13.
 */
class StaffInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $organizationName,
        public string $roleLabel,
        public string $acceptUrl,
        public string $expiresAtDisplay,
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('email.staff_invitation_subject', [
                'organization' => $this->organizationName,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.platform.staff-invitation',
            with: [
                'organizationName' => $this->organizationName,
                'roleLabel' => $this->roleLabel,
                'acceptUrl' => $this->acceptUrl,
                'expiresAtDisplay' => $this->expiresAtDisplay,
            ],
        );
    }
}
