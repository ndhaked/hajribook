<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\AccountSession;
use App\Services\Auth\AccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in app endpoints: needs "Authorization: Bearer <accessToken>" (API.md §1, §1.2).
 * The session is checked on every call, so a force logout, a suspension or an account deletion
 * takes effect on the phone's next call. Failures are 401 TOKEN_EXPIRED.
 *
 * Use as "app.auth" or "app.auth:contractor" / "app.auth:worker" to require the session's role.
 * After it, $request->attributes has "account" and "appSession".
 */
class AuthenticateApp
{
    public function __construct(protected AccessToken $tokens)
    {
    }

    public function handle(Request $request, Closure $next, ?string $role = null): Response
    {
        $claims = $request->bearerToken() ? $this->tokens->verify($request->bearerToken()) : null;

        if (! $claims) {
            throw ApiException::tokenExpired();
        }

        $session = AccountSession::with('account.contractor')->find($claims['sid']);

        if (! $session || ! $session->isLive() || ! $session->account || $session->account_id !== $claims['sub']) {
            throw ApiException::tokenExpired();
        }

        if ($role && $session->role !== $role) {
            throw ApiException::forbidden("Only a {$role} can do this.");
        }

        $request->attributes->set('account', $session->account);
        $request->attributes->set('appSession', $session);

        return $next($request);
    }
}
