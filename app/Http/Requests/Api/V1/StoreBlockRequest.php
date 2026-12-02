<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreBlockRequest extends FormRequest
{
    /**
     * Only the shape is checked here. Whether the member exists, and that it isn't the requester, is enforced by
     * {@see User::block()} so every caller gets the same rules and messages.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'member_id' => ['required', 'integer'],
        ];
    }
}
