<?php

return [

    /*
    | One-time passwords (login, registration, password reset, mobile apps).
    */
    'otp' => [
        'expires_minutes'  => (int) env('OTP_EXPIRES_MINUTES', 15),
        'max_attempts'     => (int) env('OTP_MAX_ATTEMPTS', 5),
        'resend_cooldown'  => (int) env('OTP_RESEND_COOLDOWN', 45), // seconds
        'max_sends_daily'  => (int) env('OTP_MAX_SENDS_DAILY', 15),
    ],

    /*
    | Password login. The first limit is per account and IP address, the second
    | per account across all addresses.
    */
    'login' => [
        'max_attempts'         => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'decay_seconds'        => (int) env('LOGIN_DECAY_SECONDS', 60),
        'max_attempts_hourly'  => (int) env('LOGIN_MAX_ATTEMPTS_HOURLY', 30),
    ],

    // Requests per minute from one IP address to all sign-in endpoints together.
    'auth_requests_per_minute' => (int) env('AUTH_REQUESTS_PER_MINUTE', 30),

];
