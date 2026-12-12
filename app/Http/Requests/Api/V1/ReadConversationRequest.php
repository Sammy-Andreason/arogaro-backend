<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `up_to`: the newest message the member has seen, which must be a message in the conversation of the route's conversation.
 */
class ReadConversationRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'up_to' => ['required', 'integer', Rule::exists('messages', 'id')->where('match_id', $this->route('conversation')->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'up_to.exists' => "This message isn't in this conversation.",
        ];
    }
}
