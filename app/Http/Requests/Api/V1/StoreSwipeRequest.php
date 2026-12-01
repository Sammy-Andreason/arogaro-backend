<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\SwipeAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSwipeRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'target_id' => ['required', 'integer'],
            'action' => ['required', Rule::enum(SwipeAction::class)],
        ];
    }
}
