<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Dzongkhag;
use App\Enums\Gender;
use App\Enums\Language;
use App\Enums\Purpose;
use App\Enums\Qualification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Every field is optional so the app can save one screen at a time, but a field that is sent cannot be cleared
     * when onboarding needs it.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:50'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:50'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:50'],
            'birthday' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                'before_or_equal:'.now()->subYears(config('profile.minimum_age'))->toDateString(),
                'after:'.now()->subYears(config('profile.maximum_age'))->toDateString(),
            ],
            'gender' => ['sometimes', 'required', Rule::enum(Gender::class)],
            'interested_in' => ['sometimes', 'required', 'array', 'min:1'],
            'interested_in.*' => ['distinct', Rule::enum(Gender::class)],
            'home_dzongkhag' => ['sometimes', 'required', Rule::enum(Dzongkhag::class)],
            'purpose' => ['sometimes', 'required', Rule::enum(Purpose::class)],
            'qualification' => ['sometimes', 'nullable', Rule::enum(Qualification::class)],
            'languages' => ['sometimes', 'array'],
            'languages.*' => ['distinct', Rule::enum(Language::class)],
            'interests' => ['sometimes', 'array', 'max:'.config('profile.max_interests')],
            'interests.*' => ['bail', 'integer', 'distinct', 'exists:interests,id'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:'.config('profile.bio_max_length')],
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
            'birthday.before_or_equal' => 'You must be at least '.config('profile.minimum_age').' to use AroGaro.',
            'birthday.after' => 'Enter your real birthday.',
            'birthday.date_format' => 'Enter your birthday as YYYY-MM-DD.',
            'interested_in.required' => 'Choose at least one gender you\'d like to meet.',
            'interested_in.min' => 'Choose at least one gender you\'d like to meet.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'home_dzongkhag' => 'home dzongkhag',
            'interested_in' => 'who you\'d like to meet',
        ];
    }
}
