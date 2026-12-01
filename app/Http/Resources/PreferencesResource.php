<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class PreferencesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'age_min' => $this->preferred_age_min,
            'age_max' => $this->preferred_age_max,
            'dzongkhags' => $this->preferred_dzongkhags->pluck('value')->values()->all(),
        ];
    }
}
