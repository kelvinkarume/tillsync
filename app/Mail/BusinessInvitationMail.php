<?php

namespace App\Mail;

use App\Models\BusinessInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BusinessInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public BusinessInvitation $invitation, public string $inviteUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Invitation to '.$this->invitation->business->name.' on TillSync');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.business-invitation');
    }
}
