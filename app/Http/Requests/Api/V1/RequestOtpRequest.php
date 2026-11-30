<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\BhutanPhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class RequestOtpRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => BhutanPhoneNumber::normalize($this->input('phone')) ?? $this->input('phone')]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', new BhutanPhoneNumber],
        ];
    }
}
