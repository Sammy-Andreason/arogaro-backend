<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\OtpVerification;
use App\Exceptions\MemberLockedOut;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use App\Models\PhoneOtp;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class VerifyOtpController extends Controller
{
    /**
     * Exchange a sign-in code for an API token, creating an unfinished member the first time a phone signs in.
     *
     * @throws ValidationException
     * @throws MemberLockedOut
     */
    public function __invoke(VerifyOtpRequest $request): JsonResponse
    {
        $phone = $request->validated('phone');

        $outcome = PhoneOtp::attempt($phone, $request->validated('code'));

        if ($outcome !== OtpVerification::Verified) {
            throw ValidationException::withMessages(['code' => match ($outcome) {
                OtpVerification::TooManyAttempts => 'Too many incorrect attempts. Request a new code.',
                default => 'The code is invalid or has expired.',
            }]);
        }

        $member = User::signInWithVerifiedPhone($phone);

        if ($member->status->signInRefusal() !== null) {
            throw new MemberLockedOut($member);
        }

        return response()->json([
            'token' => $member->createToken($request->validated('device_name') ?? 'mobile')->plainTextToken,
            'token_type' => 'Bearer',
            'new_member' => $member->wasRecentlyCreated,
            'user' => new UserResource($member),
        ]);
    }
}
