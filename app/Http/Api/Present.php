<?php

namespace App\Http\Api;

use App\Models\Account;
use App\Models\OtpChallenge;

/** The JSON shapes shared by many endpoints (API.md §1.3). Timestamps are epoch milliseconds. */
class Present
{
    public static function account(Account $account): array
    {
        $account->loadMissing('contractor');

        return [
            'id' => $account->id,
            'name' => $account->name,
            'mobile' => $account->mobile,
            'email' => $account->email,
            'emailVerified' => $account->emailVerified(),
            'photoUrl' => $account->photo_url,
            'village' => $account->village,
            'city' => $account->city,
            'district' => $account->district,
            'state' => $account->state,
            'pincode' => $account->pincode,
            'roles' => $account->roles(),
            'contractor' => $account->contractor ? [
                'id' => $account->contractor->id,
                'status' => $account->contractor->status,
                'rejectReason' => $account->contractor->reject_reason,
            ] : null,
        ];
    }

    public static function challenge(OtpChallenge $challenge): array
    {
        return array_filter([
            'challengeId' => $challenge->id,
            'emailMasked' => self::maskEmail($challenge->email),
            'expiresAt' => $challenge->expires_at->getTimestampMs(),
            'resendAfter' => $challenge->resend_after->getTimestampMs(),
            // Staging only (HAJRI_DEV_OTP): the code itself, so QA needs no inbox
            'devOtp' => $challenge->dev_code,
        ], fn ($v) => $v !== null);
    }

    /** "ramji.prajapat@gmail.com" → "ra•••@gmail.com" */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).'•••@'.$domain;
    }
}
