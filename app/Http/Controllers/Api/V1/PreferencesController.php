<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdatePreferencesRequest;
use App\Http\Resources\PreferencesResource;
use Illuminate\Http\Request;

class PreferencesController extends Controller
{
    /**
     * The signed-in member's match preferences.
     */
    public function show(Request $request): PreferencesResource
    {
        return new PreferencesResource($request->user());
    }

    /**
     * Replace the signed-in member's match preferences.
     */
    public function update(UpdatePreferencesRequest $request): PreferencesResource
    {
        $data = $request->validated();

        $member = $request->user();
        $member->update([
            'preferred_age_min' => $data['age_min'],
            'preferred_age_max' => $data['age_max'],
            'preferred_dzongkhags' => $data['dzongkhags'],
        ]);

        return new PreferencesResource($member);
    }
}
