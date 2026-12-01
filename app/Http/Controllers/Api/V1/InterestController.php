<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InterestResource;
use App\Models\Interest;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InterestController extends Controller
{
    /**
     * Every interest a member can pick, ordered by name.
     */
    public function index(): AnonymousResourceCollection
    {
        return InterestResource::collection(Interest::query()->orderBy('name')->get());
    }
}
