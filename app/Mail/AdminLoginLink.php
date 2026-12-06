<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The email with a web admin's set-password link. Carries no password. */
class AdminLoginLink extends Mailable
{
    public function __construct(public User $user, public string $url, public string $churchName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your {$this->churchName} Flock admin login");
    }

    public function content(): Content
    {
        return new Content(text: 'emails.admin-login-link');
    }
}
