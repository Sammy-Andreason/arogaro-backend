<?php

namespace App\Http\Requests\Api\V1\Concerns;

use App\Rules\BhutanPhoneNumber;

trait NormalizesPhone
{
    /**
     * Replace `phone` with its E.164 form when it is a valid Bhutan mobile number, else leave the raw input.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => BhutanPhoneNumber::normalize($this->input('phone')) ?? $this->input('phone')]);
    }
}
