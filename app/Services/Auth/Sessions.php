<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Http\Api\Present;
use App\Models\Account;
use App\Models\AccountSession;
use App\Models\RefreshToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Logins of the mobile app (API.md §1.3 Session, §2.5, §8).
 * Access token: 15-minute JWT. Refresh token: opaque, 30 days, rotated on every refresh.
 * Presenting a refresh token that was already used revokes the whole session (token family).
 */
class Sessions
{
    public function __construct(protected AccessToken $accessTokens)
    {
    }

    /** Starts a new login and returns the Session object for the response. */
    public function start(Account $account, string $role, Request $request): array
    {
        $session = AccountSession::create([
            'account_id' => $account->id,
            'role' => $role,
            'device_id' => Str::limit((string) $request->header('X-Device-Id'), 64, '') ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'expires_at' => now()->addDays(config('hajri.refresh_token_days')),
            'last_used_at' => now(),
        ]);

        $account->forceFill(['last_login_at' => now()])->save();

        return $this->issue($session, $account);
    }

    /** POST /auth/refresh: swaps a refresh token for a new access + refresh token. */
    public function refresh(string $refreshToken): array
    {
        // null = reuse detected; the revoke must be committed before the error goes out
        $session = DB::transaction(function () use ($refreshToken) {
            $token = RefreshToken::with('session.account')
                ->where('token_hash', hash('sha256', $refreshToken))
                ->lockForUpdate()
                ->first();

            if (! $token || ! $token->session || ! $token->session->account) {
                throw $this->invalid();
            }

            $session = $token->session;

            if ($token->used_at !== null) {
                // An old token came back: someone else has a copy. Log this device out everywhere it's used.
                $session->update(['revoked_at' => now()]);

                return null;
            }

            if ($token->expires_at->isPast() || ! $session->isLive()) {
                throw $this->invalid();
            }

            $token->update(['used_at' => now()]);
            $session->update(['last_used_at' => now()]);

            return $session;
        });

        if (! $session) {
            throw $this->invalid();
        }

        return $this->issue($session, $session->account);
    }

    /**
     * New tokens for an existing session, dropping its old refresh tokens (after a password change).
     * Old tokens are deleted, not marked used, so presenting one is simply invalid and doesn't revoke this session.
     */
    public function renew(AccountSession $session): array
    {
        $session->refreshTokens()->delete();

        return $this->issue($session, $session->account);
    }

    public function revoke(AccountSession $session): void
    {
        $session->update(['revoked_at' => now()]);
    }

    /** Revokes every live session of an account, optionally keeping one. Returns how many were revoked. */
    public function revokeAll(Account $account, ?AccountSession $except = null): int
    {
        return AccountSession::where('account_id', $account->id)
            ->whereNull('revoked_at')
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->update(['revoked_at' => now()]);
    }

    protected function issue(AccountSession $session, Account $account): array
    {
        $refreshToken = Str::random(64);
        $expiresAt = now()->addMinutes(config('hajri.access_token_minutes'));

        RefreshToken::create([
            'session_id' => $session->id,
            'token_hash' => hash('sha256', $refreshToken),
            'expires_at' => $session->expires_at,
        ]);

        return [
            'accessToken' => $this->accessTokens->issue($account->id, $session->id, $session->role, $expiresAt->getTimestamp()),
            'refreshToken' => $refreshToken,
            'expiresAt' => $expiresAt->getTimestampMs(),
            'role' => $session->role,
            'account' => Present::account($account),
        ];
    }

    protected function invalid(): ApiException
    {
        return ApiException::make('REFRESH_INVALID', 'Refresh token is invalid or expired.', 401);
    }
}
