<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Account;
use App\Models\Contractor;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks an app user's role + mobile + password with the rules of POST /auth/login (API.md §2.4).
 * Used by the app API and the public delete-account page.
 */
class AppAuth
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_SECONDS = 15 * 60;

    /** @param 'contractor'|'worker' $role */
    public function attempt(string $role, string $mobile, string $password): Account
    {
        $mobile = preg_replace('/\D/', '', $mobile);
        $key = 'app-login|'.$mobile;

        // 5 wrong passwords per mobile per 15 minutes
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ApiException::make('TOO_MANY_ATTEMPTS', 'Too many attempts.', 429, ['retryAfter' => RateLimiter::availableIn($key)]);
        }

        $account = Account::with('contractor')->where('mobile', $mobile)->first();

        if (! $account || ! Hash::check($password, $account->password)) {
            RateLimiter::hit($key, self::LOCK_SECONDS);

            throw ApiException::make('INVALID_CREDENTIALS', 'Wrong mobile or password.', 401);
        }

        RateLimiter::clear($key);

        if (! in_array($role, $account->roles(), true)) {
            throw ApiException::make('ROLE_NOT_ENABLED', "This account has no {$role} role.", 403);
        }

        // A contractor waiting for approval logs in normally (a 200, not an error); rejected and suspended ones can't
        if ($role === 'contractor') {
            $contractor = $account->contractor;

            if ($contractor->status === Contractor::REJECTED) {
                throw ApiException::make('ACCOUNT_REJECTED', 'Account not approved.', 403, ['reason' => $contractor->reject_reason]);
            }

            if ($contractor->status === Contractor::SUSPENDED) {
                throw ApiException::make('ACCOUNT_SUSPENDED', 'Account suspended.', 403, ['reason' => $contractor->suspend_reason]);
            }
        }

        return $account;
    }
}
