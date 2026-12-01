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

    /**
     * Messages the app can show as they are.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'age_min.min' => 'The youngest age you can choose is :min.',
            'age_max.gte' => 'The oldest age can\'t be lower than the youngest.',
            'dzongkhags.required' => 'Choose at least one dzongkhag.',
            'dzongkhags.min' => 'Choose at least one dzongkhag.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'age_min' => 'youngest age',
            'age_max' => 'oldest age',
        ];
    }
}
