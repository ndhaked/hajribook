<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Api\ApiResponse;
use App\Http\Api\Present;
use App\Models\Account;
use App\Models\Contractor;
use App\Models\OtpChallenge;
use App\Models\Site;
use App\Services\AppAuth;
use App\Services\Auth\Otps;
use App\Services\Auth\Sessions;
use App\Services\WorkerMatching;
use App\Support\Rev;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** API.md §2.1–2.7 */
class AuthController extends ApiController
{
    public function __construct(
        protected Otps $otps,
        protected Sessions $sessions,
        protected WorkerMatching $matching,
    ) {
    }

    /** POST /auth/signup: sends an OTP, or (worker without email) creates the account right away. */
    public function signup(Request $request): JsonResponse
    {
        $this->normalize($request);

        $data = $request->validate([
            'role' => ['required', 'in:contractor,worker'],
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['nullable', 'required_if:role,contractor', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'max:64'],
            'contractor' => ['required_if:role,contractor', 'array'],
            'contractor.trade' => ['required_if:role,contractor', 'string', 'max:100'],
            'contractor.firstSiteName' => ['required_if:role,contractor', 'string', 'max:150'],
        ]);

        $this->ensureFree($data['role'], $data['mobile'], $data['email'] ?? null);

        // A worker without email is created straight away; mobile matching has already run in the response
        if ($data['role'] === 'worker' && empty($data['email'])) {
            $account = Account::create([
                'name' => trim($data['name']),
                'mobile' => $data['mobile'],
                'password' => $data['password'],
                'is_worker' => true,
            ]);

            return ApiResponse::ok([
                'challenge' => null,
                'session' => $this->sessions->start($account, 'worker', $request),
                'worker' => $this->matching->forNewWorker($account),
            ], 201);
        }

        $challenge = $this->otps->send(OtpChallenge::SIGNUP, $data['email'], payload: [
            'role' => $data['role'],
            'name' => trim($data['name']),
            'mobile' => $data['mobile'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'trade' => $data['contractor']['trade'] ?? null,
            'firstSiteName' => $data['contractor']['firstSiteName'] ?? null,
        ]);

        return ApiResponse::ok(['challenge' => Present::challenge($challenge), 'session' => null], 201);
    }

    /** POST /auth/signup/verify: creates the account once the email OTP is right. */
    public function verifySignup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challengeId' => ['required', 'string'],
            'otp' => ['required', 'string'],
        ]);

        $challenge = $this->otps->verify($data['challengeId'], $data['otp'], OtpChallenge::SIGNUP);
        $p = $challenge->payload;

        $account = DB::transaction(function () use ($p) {
            // Someone else may have finished signing up with this mobile or email in the meantime
            $this->ensureFree($p['role'], $p['mobile'], $p['email']);

            $account = Account::create([
                'name' => $p['name'],
                'mobile' => $p['mobile'],
                'email' => $p['email'],
                'email_verified_at' => now(),
                'password' => $p['password'],
                'is_worker' => $p['role'] === 'worker',
            ]);

            if ($p['role'] === 'contractor') {
                $autoApprove = config('hajri.auto_approve_contractors') && ! app()->isProduction();

                $contractor = Contractor::create([
                    'account_id' => $account->id,
                    'status' => $autoApprove ? Contractor::ACTIVE : Contractor::PENDING,
                    'approved_at' => $autoApprove ? now() : null,
                    'trade' => $p['trade'],
                    'first_site_name' => $p['firstSiteName'],
                    'settings_updated_at_ms' => now()->getTimestampMs(),
                    'settings_rev' => Rev::next(),
                ]);

                // The first site is created on the server (API.md §2.2)
                Site::create([
                    'contractor_id' => $contractor->id,
                    'name' => $p['firstSiteName'],
                    'updated_at_ms' => now()->getTimestampMs(),
                    'rev' => Rev::next(),
                ]);
            }

            return $account;
        });

        return ApiResponse::ok([
            'session' => $this->sessions->start($account, $p['role'], $request),
            'worker' => $p['role'] === 'worker' ? $this->matching->forNewWorker($account) : null,
        ]);
    }

    /** POST /auth/otp/resend */
    public function resendOtp(Request $request): JsonResponse
    {
        $data = $request->validate(['challengeId' => ['required', 'string']]);

        return ApiResponse::ok(Present::challenge($this->otps->resend($data['challengeId'])));
    }

    /** POST /auth/login. A contractor waiting for approval gets a normal 200 Session. */
    public function login(Request $request, AppAuth $auth): JsonResponse
    {
        $this->normalize($request);

        $data = $request->validate([
            'role' => ['required', 'in:contractor,worker'],
            'mobile' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $account = $auth->attempt($data['role'], $data['mobile'], $data['password']);

        return ApiResponse::ok($this->sessions->start($account, $data['role'], $request));
    }

    /** POST /auth/refresh */
    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate(['refreshToken' => ['required', 'string']]);

        return ApiResponse::ok($this->sessions->refresh($data['refreshToken']));
    }

    /** POST /auth/logout: ends this device's session (all its refresh tokens). */
    public function logout(Request $request): JsonResponse
    {
        $this->sessions->revoke($this->appSession($request));

        return ApiResponse::ok();
    }

    /** GET /auth/me: used by the "Account under review" screen ("Check again") and on app start. */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(Present::account($this->account($request)));
    }

    /** MOBILE_TAKEN / EMAIL_TAKEN / ACCOUNT_EXISTS_OTHER_ROLE (API.md §2.1, OQ-12). */
    protected function ensureFree(string $role, string $mobile, ?string $email): void
    {
        $existing = Account::with('contractor')->where('mobile', $mobile)->first();

        if ($existing) {
            throw in_array($role, $existing->roles(), true)
                ? ApiException::field('mobile', 'This mobile number already has an account.', 'MOBILE_TAKEN', 409)
                : ApiException::field('mobile', 'This mobile number already has an account with the other role.', 'ACCOUNT_EXISTS_OTHER_ROLE', 409);
        }

        if ($email && Account::where('email', $email)->exists()) {
            throw ApiException::field('email', 'This email already has an account.', 'EMAIL_TAKEN', 409);
        }
    }
}
