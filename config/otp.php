<?php

return [

    /*
    |--------------------------------------------------------------------------
    | One-time codes sent by SMS
    |--------------------------------------------------------------------------
    |
    | Used to verify a phone number at registration and to reset a password.
    | Codes are stored only as an HMAC, expire quickly and lock after a few
    | wrong attempts.
    |
    */

    'length' => (int) env('OTP_LENGTH', 6),

    'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),

    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    // Minimum wait before asking for a new code for the same number.
    'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),

    // Codes sent to the same number per hour, whatever the purpose.
    'max_per_hour' => (int) env('OTP_MAX_PER_HOUR', 5),

    // Requests per minute from the same IP address (all numbers together).
    'max_per_minute_per_ip' => (int) env('OTP_MAX_PER_MINUTE_PER_IP', 10),

    /*
    |--------------------------------------------------------------------------
    | SMS driver
    |--------------------------------------------------------------------------
    |
    | "log":   writes the message to the "sms" log channel (local development
    |          only; refused in production).
    | "array": keeps messages in memory (automated tests).
    |
    | The real provider is still to be chosen (see docs/16_PLANO_MVP.md,
    | decisions before Phase 1). It will be added as another driver.
    |
    */

    'sms_driver' => env('SMS_DRIVER', 'log'),

];
