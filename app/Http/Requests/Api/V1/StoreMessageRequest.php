<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\MessageType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new message: a text `body`, an `image` file, or a `voice` file with its `duration` in seconds. Each field is
 * refused on the other types, so an image or voice note never carries a body. A body of only whitespace arrives as
 * null (the global TrimStrings and ConvertEmptyStringsToNull middleware), so `required_if` also refuses it.
 */
class StoreMessageRequest extends FormRequest
{
    /**
     * Lowercase `client_id`: iOS sends UUIDs in upper case, and databases differ on whether case counts for storage and
     * uniqueness, so one retry in either case must find the same message.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('client_id'))) {
            $this->merge(['client_id' => strtolower($this->input('client_id'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $text = MessageType::Text->value;
        $maxSide = config('chat.image_max_side');
        $onlyFor = fn (MessageType $type): array => ['bail', "prohibited_unless:type,{$type->value}", "required_if:type,{$type->value}"];

        return [
            'type' => ['required', Rule::enum(MessageType::class)],
            'body' => ['nullable', "prohibited_unless:type,{$text}", "required_if:type,{$text}", 'string', 'max:'.config('chat.message_max_length')],
            'image' => [
                ...$onlyFor(MessageType::Image),
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:'.config('chat.image_max_kilobytes'),
                "dimensions:max_width={$maxSide},max_height={$maxSide}",
            ],
            'voice' => [
                ...$onlyFor(MessageType::Voice),
                'file',
                'mimetypes:'.implode(',', config('chat.voice_mime_types')),
                'max:'.config('chat.voice_max_kilobytes'),
            ],
            'duration' => [
                ...$onlyFor(MessageType::Voice),
                'integer',
                'min:1',
                'max:'.config('chat.voice_max_seconds'),
            ],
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
            'image.required_if' => 'Choose a photo to send.',
            'image.mimes' => 'Choose a JPG, PNG or WebP photo.',
            'image.max' => 'Photos can be up to '.intdiv(config('chat.image_max_kilobytes'), 1024).' MB.',
            'image.dimensions' => 'Photos can be up to '.config('chat.image_max_side').' pixels on each side.',
            'voice.required_if' => 'Record a voice note first.',
            'voice.mimetypes' => 'Send the voice note as an M4A recording.',
            'voice.max' => 'Voice notes can be up to '.intdiv(config('chat.voice_max_kilobytes'), 1024).' MB.',
            'duration.required_if' => 'Record a voice note first.',
            'duration.min' => 'Record a voice note first.',
            'duration.max' => 'Voice notes can be up to '.intdiv(config('chat.voice_max_seconds'), 60).' minutes.',
        ];
    }
}
