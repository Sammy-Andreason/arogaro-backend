<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePhotoRequest;
use App\Http\Resources\PhotoResource;
use App\Models\Photo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PhotoController extends Controller
{
    /**
     * Add a photo to the signed-in member's profile. It starts pending staff review.
     */
    public function store(StorePhotoRequest $request): JsonResponse
    {
        $photo = Photo::storeUpload($request->user(), $request->file('photo'));

        return (new PhotoResource($photo))
            ->additional(['meta' => ['onboarded' => $request->user()->fresh()->isOnboarded()]])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Remove one of the signed-in member's photos. Another member's photo is a 404.
     */
    public function destroy(Request $request, int $photo): Response
    {
        $request->user()->photos()->findOrFail($photo)->removeFromProfile();

        return response()->noContent();
    }
}
