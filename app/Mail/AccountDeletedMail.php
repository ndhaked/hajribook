<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Your account was deleted on your request." in Hindi and English (ADMIN_PANEL.md §10). */
class AccountDeletedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'खाता हटा दिया गया / Your Hajri Book account was deleted');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.account-deleted', with: [
            'supportEmail' => config('hajri.support_email'),
        ]);
    }
}
