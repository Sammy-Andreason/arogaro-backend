<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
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
}
