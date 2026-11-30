<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\OtpVerification;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use App\Models\PhoneOtp;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class VerifyOtpController extends Controller
{
    /**
     * Exchange a sign-in code for an API token, creating an unfinished member the first time a phone signs in.
     *
     * @throws ValidationException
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

        [$member, $isNewMember] = $this->findOrCreateMember($phone);

        if ($member->phone_verified_at === null) {
            $member->forceFill(['phone_verified_at' => now()])->save();
        }

        $refusal = $member->status->signInRefusal();

        if ($refusal !== null) {
            return response()->json(['message' => $refusal, 'status' => $member->status->value], 403);
        }

        return response()->json([
            'token' => $member->createToken($request->validated('device_name') ?? 'mobile')->plainTextToken,
            'token_type' => 'Bearer',
            'new_member' => $isNewMember,
            'user' => new UserResource($member),
        ]);
    }

    /**
     * @return array{0: User, 1: bool} The member, and whether this request created it.
     */
    private function findOrCreateMember(string $phone): array
    {
        $member = User::where('phone', $phone)->first();

        if ($member !== null) {
            return [$member, false];
        }

        try {
            $member = (new User)->forceFill(['phone' => $phone, 'phone_verified_at' => now()]);
            $member->save();

            return [$member, true];
        } catch (UniqueConstraintViolationException) {
            return [User::where('phone', $phone)->firstOrFail(), false];
        }
    }
}
