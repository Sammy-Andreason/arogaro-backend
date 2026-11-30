<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RequestOtpRequest;
use App\Models\PhoneOtp;
use App\Notifications\OneTimeCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Notification;

class RequestOtpController extends Controller
{
    /**
     * Send a sign-in code to the phone. The response is the same whether or not a member exists or is banned.
     */
    public function __invoke(RequestOtpRequest $request): JsonResponse
    {
        $phone = $request->validated('phone');

        $secondsUntilResend = PhoneOtp::secondsUntilResend($phone);

        if ($secondsUntilResend > 0) {
            return $this->tooSoon($secondsUntilResend);
        }

        $code = PhoneOtp::issue($phone);

        if ($code === null) {
            return $this->tooSoon(config('otp.resend_cooldown_seconds'));
        }

        Notification::route('sms', $phone)->notify(new OneTimeCode($code));

        return response()->json([
            'message' => 'Code sent.',
            'expires_in' => config('otp.ttl_minutes') * 60,
            'resend_in' => config('otp.resend_cooldown_seconds'),
        ], 202);
    }

    private function tooSoon(int $seconds): JsonResponse
    {
        return response()->json([
            'message' => 'Please wait before requesting another code.',
            'resend_in' => $seconds,
        ], 429, ['Retry-After' => $seconds]);
    }
}
