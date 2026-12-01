<?php

namespace App\Http\Resources;

use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member as other members see them in the deck: first name only, age instead of birthday, approved photos only,
 * and no preferences or account status. Expects `approvedPhotos`, `interests` and the `match` score to be set.
 *
 * @mixin User
 */
class MemberCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'age' => $this->age,
            'zodiac_sign' => $this->zodiacSign?->value,
            'gender' => $this->gender?->value,
            'home_dzongkhag' => $this->home_dzongkhag?->value,
            'purpose' => $this->purpose?->value,
            'qualification' => $this->qualification?->value,
            'languages' => $this->languages?->pluck('value')->all() ?? [],
            'bio' => $this->bio,
            'verified' => $this->isVerified(),
            'interests' => InterestResource::collection($this->interests),
            'photos' => $this->approvedPhotos->values()->map(fn (Photo $photo, int $index): array => [
                'id' => $photo->id,
                'url' => $photo->url,
                'position' => $index + 1,
            ])->all(),
            'match' => (int) $this->match,
        ];
    }
}
