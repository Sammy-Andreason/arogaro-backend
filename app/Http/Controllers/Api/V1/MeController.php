<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;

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
        $member = $request->user()->updateProfile($request->validated());

        return new UserResource($member->load(['photos', 'interests']));
    }
}
