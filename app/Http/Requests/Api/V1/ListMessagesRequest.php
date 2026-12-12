<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * One page of a conversation: `before` or `after` a message id (never both), and `per_page` up to `chat.max_per_page`.
 */
class ListMessagesRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'before' => ['sometimes', 'integer', 'min:1', 'prohibits:after'],
            'after' => ['sometimes', 'integer', 'min:1', 'prohibits:before'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.config('chat.max_per_page')],
        ];
    }

    public function perPage(): int
    {
        return $this->integer('per_page', config('chat.per_page'));
    }
}
