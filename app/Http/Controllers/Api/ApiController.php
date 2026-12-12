<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountSession;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    /** The signed-in account (set by the app.auth middleware). */
    protected function account(Request $request): Account
    {
        return $request->attributes->get('account');
    }

    protected function appSession(Request $request): AccountSession
    {
        return $request->attributes->get('appSession');
    }

    /** Emails are lowercase and trimmed (API.md §1); mobiles are digits only. */
    protected function normalize(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email'))) ?: null]);
        }

        if (is_string($request->input('mobile'))) {
            $request->merge(['mobile' => preg_replace('/\D/', '', $request->input('mobile'))]);
        }
    }
}
