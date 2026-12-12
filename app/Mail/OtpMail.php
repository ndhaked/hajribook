<?php

namespace App\Mail;

use App\Models\OtpChallenge;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The 6-digit code email, in the app's language (API.md §1). */
class OtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $code, public string $purpose, public string $lang, public int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        $hi = $this->lang === 'hi';

        return new Envelope(subject: match ($this->purpose) {
            OtpChallenge::SIGNUP => $hi ? "हाज़िरी बुक: आपका कोड {$this->code}" : "Hajri Book: your code is {$this->code}",
            OtpChallenge::RESET => $hi ? "हाज़िरी बुक: पासवर्ड बदलने का कोड {$this->code}" : "Hajri Book: password reset code {$this->code}",
            default => $hi ? "हाज़िरी बुक: कोड {$this->code}" : "Hajri Book: code {$this->code}",
        });
    }

    public function content(): Content
    {
        return new Content(view: 'emails.otp', with: ['supportEmail' => config('hajri.support_email')]);
    }
}
