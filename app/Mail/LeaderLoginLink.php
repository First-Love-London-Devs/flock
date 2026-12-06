<?php

namespace App\Mail;

use App\Models\Leader;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The email with a leader's set-password link. Carries no password. */
class LeaderLoginLink extends Mailable
{
    public function __construct(public Leader $leader, public string $url, public string $churchName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your {$this->churchName} Flock login");
    }

    public function content(): Content
    {
        return new Content(text: 'emails.leader-login-link');
    }
}
