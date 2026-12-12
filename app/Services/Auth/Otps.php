<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Mail\OtpMail;
use App\Models\OtpChallenge;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Email OTPs (API.md §2.1–2.3, §8): 6 digits, valid 10 minutes, 30 s between sends,
 * 5 sends per hour per email, 20 per day per IP, 5 tries per code.
 */
class Otps
{
    public function send(string $purpose, string $email, ?string $accountId = null, ?array $payload = null): OtpChallenge
    {
        $this->throttleSend($email);

        $code = $this->newCode();

        $challenge = OtpChallenge::create([
            'purpose' => $purpose,
            'account_id' => $accountId,
            'email' => $email,
            'code_hash' => Hash::make($code),
            'dev_code' => $this->devMode() ? $code : null,
            'payload' => $payload,
            'locale' => $this->locale(),
            'expires_at' => now()->addMinutes(config('hajri.otp_minutes')),
            'resend_after' => now()->addSeconds(config('hajri.otp_resend_seconds')),
        ]);

        $this->mail($challenge, $code);

        return $challenge;
    }

    /** POST /auth/otp/resend: same challenge id, new code (API.md §2.3). */
    public function resend(string $challengeId): OtpChallenge
    {
        $challenge = $this->find($challengeId);

        if ($challenge->resend_after->isFuture()) {
            throw ApiException::make('RESEND_TOO_SOON', 'Wait before asking for a new code.', 429, [
                'retryAfter' => max(1, (int) ceil(now()->diffInSeconds($challenge->resend_after))),
            ]);
        }

        $this->throttleSend($challenge->email);

        $code = $this->newCode();

        $challenge->update([
            'code_hash' => Hash::make($code),
            'dev_code' => $this->devMode() ? $code : null,
            'attempts' => 0,
            'sends' => $challenge->sends + 1,
            'locale' => $this->locale(),
            'expires_at' => now()->addMinutes(config('hajri.otp_minutes')),
            'resend_after' => now()->addSeconds(config('hajri.otp_resend_seconds')),
        ]);

        $this->mail($challenge, $code);

        return $challenge;
    }

    /** Checks the code and marks the challenge verified. Errors follow API.md §2.2. */
    public function verify(string $challengeId, string $otp, string $purpose, ?string $accountId = null): OtpChallenge
    {
        $challenge = $this->find($challengeId, $purpose, $accountId);
        $max = config('hajri.otp_max_attempts');

        if ($challenge->attempts >= $max) {
            throw ApiException::make('OTP_LOCKED', 'Too many wrong codes. Ask for a new one.', 429);
        }

        if ($challenge->expires_at->isPast()) {
            throw ApiException::field('otp', 'The code has expired.', 'OTP_EXPIRED');
        }

        if (! Hash::check($otp, $challenge->code_hash)) {
            $challenge->increment('attempts');
            $left = $max - $challenge->attempts;

            if ($left <= 0) {
                throw ApiException::make('OTP_LOCKED', 'Too many wrong codes. Ask for a new one.', 429);
            }

            throw ApiException::field('otp', 'Wrong code', 'OTP_INVALID', 400, ['attemptsLeft' => $left]);
        }

        $challenge->update(['verified_at' => now(), 'dev_code' => null]);

        return $challenge;
    }

    /** An open (not yet verified) challenge, optionally of one purpose and belonging to one account. */
    public function find(string $challengeId, ?string $purpose = null, ?string $accountId = null): OtpChallenge
    {
        $challenge = OtpChallenge::whereKey($challengeId)
            ->whereNull('verified_at')
            ->when($purpose, fn ($q) => $q->where('purpose', $purpose))
            ->when($accountId, fn ($q) => $q->where('account_id', $accountId))
            ->first();

        return $challenge ?? throw ApiException::make('CHALLENGE_NOT_FOUND', 'This code request was not found. Start again.', 404);
    }

    protected function throttleSend(string $email): void
    {
        $perEmail = 'otp-send|'.strtolower($email);
        $perIp = 'otp-ip|'.request()->ip();

        foreach ([[$perEmail, config('hajri.otp_sends_per_hour'), 3600], [$perIp, config('hajri.otp_sends_per_ip_per_day'), 86400]] as [$key, $max, $decay]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ApiException::rateLimited(RateLimiter::availableIn($key));
            }
        }

        RateLimiter::hit($perEmail, 3600);
        RateLimiter::hit($perIp, 86400);
    }

    protected function mail(OtpChallenge $challenge, string $code): void
    {
        Mail::to($challenge->email)->send(new OtpMail($code, $challenge->purpose, $challenge->locale, config('hajri.otp_minutes')));
    }

    protected function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /** OTP emails use the app's language (Accept-Language: hi or en). */
    protected function locale(): string
    {
        return str_starts_with(strtolower((string) request()->header('Accept-Language')), 'en') ? 'en' : 'hi';
    }

    protected function devMode(): bool
    {
        return config('hajri.dev_otp') && ! app()->isProduction();
    }
}
