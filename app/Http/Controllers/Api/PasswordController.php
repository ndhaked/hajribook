<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Api\ApiResponse;
use App\Http\Api\Present;
use App\Models\Account;
use App\Models\OtpChallenge;
use App\Services\Auth\Otps;
use App\Services\Auth\Sessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Forgot / reset / change password (API.md §2.8, §2.9). */
class PasswordController extends ApiController
{
    public function __construct(protected Otps $otps, protected Sessions $sessions)
    {
    }

    /** POST /auth/password/forgot. The OTP always goes to the account's email. */
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', 'in:contractor,worker'],
            'channel' => ['required', 'in:mobile,email'],
            'identifier' => ['required', 'string', 'max:255'],
        ]);

        $account = $data['channel'] === 'mobile'
            ? Account::with('contractor')->where('mobile', preg_replace('/\D/', '', $data['identifier']))->first()
            : Account::with('contractor')->where('email', strtolower(trim($data['identifier'])))->first();

        if (! $account || ! in_array($data['role'], $account->roles(), true)) {
            return ApiResponse::ok(['challenge' => null, 'noEmail' => false]);
        }

        // No email: the app offers the access code from the contractor instead (§2.10)
        if (! $account->email) {
            return ApiResponse::ok(['challenge' => null, 'noEmail' => true]);
        }

        $challenge = $this->otps->send(OtpChallenge::RESET, $account->email, $account->id);

        return ApiResponse::ok(['challenge' => Present::challenge($challenge)]);
    }

    /** POST /auth/password/forgot/verify → a reset token valid for 15 minutes. */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challengeId' => ['required', 'string'],
            'otp' => ['required', 'string'],
        ]);

        $challenge = $this->otps->verify($data['challengeId'], $data['otp'], OtpChallenge::RESET);

        $resetToken = Str::random(64);
        $expiresAt = now()->addMinutes(config('hajri.reset_token_minutes'));

        $challenge->update([
            'reset_token_hash' => hash('sha256', $resetToken),
            'reset_expires_at' => $expiresAt,
        ]);

        return ApiResponse::ok(['resetToken' => $resetToken, 'expiresAt' => $expiresAt->getTimestampMs()]);
    }

    /** POST /auth/password/reset. Logs the account out everywhere. */
    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'resetToken' => ['required', 'string'],
            'newPassword' => ['required', 'string', 'min:6', 'max:64'],
        ]);

        $challenge = OtpChallenge::with('account')
            ->where('reset_token_hash', hash('sha256', $data['resetToken']))
            ->where('reset_expires_at', '>', now())
            ->first();

        if (! $challenge || ! $challenge->account) {
            throw ApiException::make('RESET_TOKEN_INVALID', 'The reset link has expired. Start again.', 400);
        }

        $challenge->account->update(['password' => $data['newPassword']]);
        $challenge->update(['reset_token_hash' => null, 'reset_expires_at' => null]);

        $this->sessions->revokeAll($challenge->account);

        return ApiResponse::ok();
    }

    /** POST /auth/password/change: fresh tokens for this device; other devices are logged out. */
    public function change(Request $request): JsonResponse
    {
        $data = $request->validate([
            'currentPassword' => ['required', 'string'],
            'newPassword' => ['required', 'string', 'min:6', 'max:64'],
        ]);

        $account = $this->account($request);

        if (! Hash::check($data['currentPassword'], $account->password)) {
            throw ApiException::field('currentPassword', 'The current password is wrong.', 'CURRENT_PASSWORD_WRONG');
        }

        $account->update(['password' => $data['newPassword']]);

        $session = $this->appSession($request);
        $this->sessions->revokeAll($account, except: $session);

        return ApiResponse::ok(['session' => $this->sessions->renew($session)]);
    }

    /** POST /auth/password/change/otp: for users who forgot the current password while signed in. */
    public function changeOtp(Request $request): JsonResponse
    {
        $account = $this->account($request);

        if (! $account->email) {
            throw ApiException::make('NO_EMAIL', 'This account has no email.', 422);
        }

        return ApiResponse::ok(Present::challenge($this->otps->send(OtpChallenge::RESET, $account->email, $account->id)));
    }
}
