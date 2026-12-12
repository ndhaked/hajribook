<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Api\ApiResponse;
use App\Models\OtpChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * QA helpers (API.md §7.1). Their routes only exist outside production, when HAJRI_DEV_KEY is set,
 * and every call needs the header X-Dev-Key.
 */
class DevController extends ApiController
{
    /** GET /dev/otp/latest?email= → { otp } (needs HAJRI_DEV_OTP=true so codes are kept). */
    public function latestOtp(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        $challenge = OtpChallenge::where('email', strtolower(trim($data['email'])))
            ->whereNotNull('dev_code')
            ->latest()
            ->first();

        if (! $challenge) {
            throw ApiException::make('NOT_FOUND', 'No open code for this email. Is HAJRI_DEV_OTP=true?', 404);
        }

        return ApiResponse::ok(['otp' => $challenge->dev_code]);
    }
}
