<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePhotoRequest extends FormRequest
{
    /**
     * The upload must be a jpg, png or webp image within the size and dimension limits in `config/profile.php`.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $minSide = config('profile.photo_min_side');
        $maxSide = config('profile.photo_max_side');

        return [
            'photo' => [
                'bail',
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:'.config('profile.photo_max_kilobytes'),
                "dimensions:min_width={$minSide},min_height={$minSide},max_width={$maxSide},max_height={$maxSide}",
            ],
        ];
    }
}
