<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\MessageType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new message. A body of only whitespace arrives as null (the global TrimStrings and ConvertEmptyStringsToNull
 * middleware), so `required_if` also refuses it.
 */
class StoreMessageRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(MessageType::class)],
            'body' => ['nullable', 'required_if:type,'.MessageType::Text->value, 'string', 'max:'.config('chat.message_max_length')],
            'client_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required_if' => 'Write a message first.',
            'body.max' => 'Messages can be up to '.config('chat.message_max_length').' characters.',
        ];
    }
}
