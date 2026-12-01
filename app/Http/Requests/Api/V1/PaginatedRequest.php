<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `page` and `per_page` for the member-facing lists (discover, matches); `per_page` is capped at `matching.max_per_page`.
 */
class PaginatedRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.config('matching.max_per_page')],
        ];
    }
}
