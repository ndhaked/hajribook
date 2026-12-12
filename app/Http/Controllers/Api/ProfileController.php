<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Api\ApiResponse;
use App\Http\Api\Present;
use App\Models\Account;
use App\Models\OtpChallenge;
use App\Services\AccountDeletion;
use App\Services\Auth\Otps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** API.md §3.1–3.3, §3.5 */
class ProfileController extends ApiController
{
    /** GET /me/profile */
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::ok(Present::account($this->account($request)));
    }

    /** PATCH /me/profile: any subset of these fields. Mobile and email can't be changed here. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'photoUrl' => ['sometimes', 'nullable', 'url', 'max:255'],
            'village' => ['sometimes', 'nullable', 'string', 'max:100'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'state' => ['sometimes', 'nullable', 'string', 'max:100'],
            'pincode' => ['sometimes', 'nullable', 'regex:/^[1-9]\d{5}$/'],
        ], [
            'pincode.regex' => 'Enter a 6-digit pincode.',
        ]);

        $columns = ['photoUrl' => 'photo_url'];
        $changes = [];

        foreach ($data as $key => $value) {
            $changes[$columns[$key] ?? $key] = is_string($value) ? (trim($value) ?: null) : $value;
        }

        $account = $this->account($request);
        $account->update($changes);

        return ApiResponse::ok(Present::account($account->fresh()));
    }

    /** POST /me/email/change: sends the OTP to the new address. */
    public function changeEmail(Request $request, Otps $otps): JsonResponse
    {
        $request->merge(['newEmail' => strtolower(trim((string) $request->input('newEmail')))]);
        $data = $request->validate(['newEmail' => ['required', 'email', 'max:255']]);
        $account = $this->account($request);

        $this->ensureEmailFree($data['newEmail'], $account);

        $challenge = $otps->send(OtpChallenge::EMAIL_CHANGE, $data['newEmail'], $account->id, ['newEmail' => $data['newEmail']]);

        return ApiResponse::ok(Present::challenge($challenge));
    }

    /** POST /me/email/verify → Account with the new, verified email. */
    public function verifyEmail(Request $request, Otps $otps): JsonResponse
    {
        $data = $request->validate([
            'challengeId' => ['required', 'string'],
            'otp' => ['required', 'string'],
        ]);

        $account = $this->account($request);
        $challenge = $otps->verify($data['challengeId'], $data['otp'], OtpChallenge::EMAIL_CHANGE, $account->id);

        DB::transaction(function () use ($account, $challenge) {
            // Someone else may have taken it while the code was on its way
            $this->ensureEmailFree($challenge->payload['newEmail'], $account);

            $account->update(['email' => $challenge->payload['newEmail'], 'email_verified_at' => now()]);
        });

        return ApiResponse::ok(Present::account($account->fresh()));
    }

    /**
     * POST /me/delete: immediate, can't be undone (API.md §3.5). A contractor's whole book goes with it;
     * a worker's contractors keep their records. Every session ends, so other phones get 401 next time.
     */
    public function destroy(Request $request, AccountDeletion $deletion): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $account = $this->account($request);
        $key = 'me-delete|'.$account->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ApiException::rateLimited(RateLimiter::availableIn($key));
        }

        if (! Hash::check($data['password'], $account->password)) {
            RateLimiter::hit($key, 15 * 60);

            throw ApiException::field('password', 'The password is wrong.', 'CURRENT_PASSWORD_WRONG');
        }

        $deletion->delete($account);
        RateLimiter::clear($key);

        return ApiResponse::ok(['deleted' => true]);
    }

    protected function ensureEmailFree(string $email, Account $account): void
    {
        if (Account::where('email', $email)->whereKeyNot($account->id)->exists()) {
            throw ApiException::field('newEmail', 'This email already has an account.', 'EMAIL_TAKEN', 409);
        }
    }
}
