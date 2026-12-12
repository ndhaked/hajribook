<?php

namespace App\Services\Auth;

/**
 * The app's short-lived access token: a JWT signed with HS256 (API.md §1.3: "JWT, ~15 min").
 * Claims: sub = account id, sid = session id, role, typ = "app". Admin tokens would use another typ,
 * so an admin token is never accepted on app endpoints and the other way round.
 */
class AccessToken
{
    public const TYPE = 'app';

    public function issue(string $accountId, string $sessionId, string $role, int $expiresAt): string
    {
        $header = $this->encode(['alg' => 'HS256', 'typ' => 'JWT']);
        $payload = $this->encode([
            'iss' => config('app.url'),
            'sub' => $accountId,
            'sid' => $sessionId,
            'role' => $role,
            'typ' => self::TYPE,
            'iat' => now()->getTimestamp(),
            'exp' => $expiresAt,
        ]);

        return "{$header}.{$payload}.".$this->sign("{$header}.{$payload}");
    }

    /** The claims, or null when the token is malformed, tampered with, of another type or expired. */
    public function verify(string $token): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return null;
        }

        [$header, $payload, $signature] = $parts;

        if (! hash_equals($this->sign("{$header}.{$payload}"), $signature)) {
            return null;
        }

        $head = $this->decode($header);
        $claims = $this->decode($payload);

        if (($head['alg'] ?? null) !== 'HS256' || ($claims['typ'] ?? null) !== self::TYPE) {
            return null;
        }

        if (! is_int($claims['exp'] ?? null) || $claims['exp'] <= now()->getTimestamp() || ! isset($claims['sub'], $claims['sid'], $claims['role'])) {
            return null;
        }

        return $claims;
    }

    protected function sign(string $data): string
    {
        return $this->base64url(hash_hmac('sha256', $data, $this->secret(), true));
    }

    protected function secret(): string
    {
        $secret = (string) config('hajri.token_secret');

        return str_starts_with($secret, 'base64:') ? base64_decode(substr($secret, 7)) : $secret;
    }

    protected function encode(array $data): string
    {
        return $this->base64url(json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    protected function decode(string $segment): array
    {
        $json = base64_decode(strtr($segment, '-_', '+/'), true);

        return is_string($json) ? (json_decode($json, true) ?: []) : [];
    }

    protected function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
