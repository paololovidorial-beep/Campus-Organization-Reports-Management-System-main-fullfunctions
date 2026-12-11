<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountInvitationMail extends Mailable
{
    use Queueable;

    public function __construct(
        public User $recipient,
        public string $activationUrl,
        public int $expiryHours,
        public ?string $assignmentLabel,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your OrgTrack Account Invitation');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.account-invitation');
    }
}
