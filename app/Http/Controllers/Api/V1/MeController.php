<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Gender;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class MeController extends Controller
{
    /**
     * The signed-in member.
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user()->load(['photos', 'interests']));
    }

    /**
     * Save the profile fields that were sent, and finish onboarding once the profile and a photo are complete.
     */
    public function update(UpdateProfileRequest $request): UserResource
    {
        $data = $request->validated();

        $member = DB::transaction(function () use ($request, $data): User {
            $member = User::whereKey($request->user()->id)->lockForUpdate()->first();

            $member->fill(Arr::except($data, ['interested_in', 'interests']));

            if (array_key_exists('interested_in', $data)) {
                foreach (Gender::cases() as $gender) {
                    $member->{$gender->interestColumn()} = in_array($gender->value, $data['interested_in'], true);
                }
            }

            $member->save();

            if (array_key_exists('interests', $data)) {
                $member->interests()->sync($data['interests']);
            }

            $member->completeOnboardingIfReady();

            return $member;
        });

        return new UserResource($member->load(['photos', 'interests']));
    }
}
