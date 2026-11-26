<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class TeamInvitation extends Mailable
{
    public function __construct(
        public string $inviteeName,
        public string $workspaceName,
        public string $roleLabel,
        public string $inviterName,
        public string $acceptUrl,
        public string $expiresOn,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "You're invited to {$this->workspaceName} on RankPulse");
    }

    public function content(): Content
    {
        return new Content(text: 'emails.team-invitation');
    }
}
