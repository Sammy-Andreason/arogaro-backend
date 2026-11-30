<?php

namespace App\Enums;

enum OtpVerification: string
{
    case Verified = 'verified';
    case Invalid = 'invalid';
    case TooManyAttempts = 'too_many_attempts';
}
