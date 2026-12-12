<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The approve / reject / suspend / reactivate emails, in Hindi and English (ADMIN_PANEL.md §10). */
class ContractorStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name, public string $action, public ?string $reason = null)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->action) {
            'approve' => 'खाता स्वीकृत / Your Hajri Book account is approved',
            'reject' => 'खाता स्वीकृत नहीं हुआ / Your Hajri Book signup was not approved',
            'suspend' => 'खाता निलंबित / Your Hajri Book account is suspended',
            'reactivate' => 'खाता फिर से चालू / Your Hajri Book account is active again',
        });
    }

    public function content(): Content
    {
        return new Content(view: 'emails.contractor-status', with: [
            'supportEmail' => config('hajri.support_email'),
        ]);
    }
}
