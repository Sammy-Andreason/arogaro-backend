<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreBlockRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'member_id' => ['required', 'integer', 'exists:users,id', 'not_in:'.$this->user()->id],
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
            'member_id.exists' => "This member isn't available.",
            'member_id.not_in' => "You can't block yourself.",
        ];
    }
}
