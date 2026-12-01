<?php

namespace App\Http\Resources;

use App\Enums\Gender;
use App\Enums\Language;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'phone' => $this->phone,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'status' => $this->status->value,
            'onboarded' => $this->isOnboarded(),
            'verified' => $this->isVerified(),
            'birthday' => $this->birthday?->toDateString(),
            'age' => $this->age,
            'zodiac_sign' => $this->zodiacSign?->value,
            'gender' => $this->gender?->value,
            'interested_in' => array_map(fn (Gender $gender): string => $gender->value, $this->interestedInGenders()),
            'home_dzongkhag' => $this->home_dzongkhag?->value,
            'purpose' => $this->purpose?->value,
            'qualification' => $this->qualification?->value,
            'languages' => $this->languages?->map(fn (Language $language): string => $language->value)->values()->all() ?? [],
            'bio' => $this->bio,
            'interests' => InterestResource::collection($this->interests),
            'photos' => PhotoResource::collection($this->photos),
        ];
    }
}
