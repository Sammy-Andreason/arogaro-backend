<?php

return [

    /*
    |--------------------------------------------------------------------------
    | One-time sign-in codes
    |--------------------------------------------------------------------------
    |
    | Shape and lifetime of the SMS code sent to a phone number, and the number
    | of wrong guesses allowed before the code is refused.
    |
    */

    'length' => 6,
    'ttl_minutes' => 5,
    'max_attempts' => 5,
    'resend_cooldown_seconds' => 60,

    /*
    |--------------------------------------------------------------------------
    | Bhutan mobile prefixes
    |--------------------------------------------------------------------------
    |
    | The first two digits of the 8-digit national number that mark a mobile
    | line. Landlines and anything else are rejected.
    |
    */

    'mobile_prefixes' => ['16', '17', '77'],

    /*
    |--------------------------------------------------------------------------
    | Rate limits
    |--------------------------------------------------------------------------
    */

    'requests_per_phone_per_hour' => 5,
    'requests_per_ip_per_hour' => 100,
    'verifies_per_phone_per_minute' => 10,
    'verifies_per_ip_per_minute' => 60,

    /*
    |--------------------------------------------------------------------------
    | SMS driver
    |--------------------------------------------------------------------------
    |
    | "log" writes the code to the application log. No real SMS provider is
    | chosen yet.
    |
    */

    'sms_driver' => env('OTP_SMS_DRIVER', 'log'),

];
