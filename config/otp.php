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
    | "fixed": sends nothing; the code is always OTP_FIXED_CODE. Only for local
    |          and staging test servers; refused everywhere else.
    | "esms":  envio real pelo eSMS Africa (ESMS_API_KEY, ESMS_SENDER_ID opcional).
    | "mozesms": envio real pela MozeSMS (MOZESMS_API_KEY, MOZESMS_API_SECRET).
    |
    */

    'sms_driver' => env('SMS_DRIVER', 'log'),

    // Código usado com SMS_DRIVER=fixed (só staging). Mesmo número de dígitos que OTP_LENGTH.
    'fixed_code' => env('OTP_FIXED_CODE', '123456'),

];
