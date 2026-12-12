<?php

return [

    // Only admins with an email on one of these domains can log in. Empty = any domain.
    'admin_email_domains' => array_filter(array_map('trim', explode(',', (string) env('ADMIN_EMAIL_DOMAINS', '')))),

    // Shown on the public delete-account page and in emails.
    'support_email' => env('SUPPORT_EMAIL', 'support@hajribook.in'),

    // Wrong admin passwords before the login is locked, and for how long (minutes).
    'admin_login_max_attempts' => 5,
    'admin_login_lock_minutes' => 15,

    /*
    | Mobile app API (API.md)
    */

    // Signs the app's access tokens. Defaults to APP_KEY; set its own value to rotate it separately.
    'token_secret' => env('APP_TOKEN_SECRET', env('APP_KEY')),
    'access_token_minutes' => 15,
    'refresh_token_days' => 30,

    // Email OTPs (API.md §8)
    'otp_minutes' => 10,
    'otp_resend_seconds' => 30,
    'otp_max_attempts' => 5,
    'otp_sends_per_hour' => 5,
    'otp_sends_per_ip_per_day' => 20,
    'reset_token_minutes' => 15,

    // Swagger docs of the app API at /api-docs. On by default except in production.
    'api_docs' => (bool) env('API_DOCS', env('APP_ENV') !== 'production'),

    /*
    | Testing helpers (API.md §7.1). Ignored when APP_ENV=production.
    */

    // Contractors become active right after the email OTP, without an admin.
    'auto_approve_contractors' => env('AUTO_APPROVE_CONTRACTORS', false),

    // Return the OTP itself in the response ("devOtp") and allow GET /v1/dev/otp/latest.
    'dev_otp' => env('HAJRI_DEV_OTP', false),

    // Header X-Dev-Key needed for the /v1/dev/* endpoints. Empty = those endpoints don't exist.
    'dev_key' => env('HAJRI_DEV_KEY'),

];
