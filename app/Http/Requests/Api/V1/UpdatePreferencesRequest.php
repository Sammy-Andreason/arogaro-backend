<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Dzongkhag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePreferencesRequest extends FormRequest
{
    /**
     * Every field is required because the request replaces the whole set of preferences.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'age_min' => ['required', 'integer', 'min:'.config('profile.minimum_age'), 'max:'.config('profile.maximum_age')],
            'age_max' => ['required', 'integer', 'gte:age_min', 'max:'.config('profile.maximum_age')],
            'dzongkhags' => ['required', 'array', 'min:1'],
            'dzongkhags.*' => ['distinct', Rule::enum(Dzongkhag::class)],
        ];
    }
}
