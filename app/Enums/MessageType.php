<?php

namespace App\Enums;

/**
 * The kind of a chat message. The value is also the request field that carries an image or voice file.
 */
enum MessageType: string
{
    case Text = 'text';
    case Image = 'image';
    case Voice = 'voice';

    /**
     * Whether the message carries a stored file.
     */
    public function hasMedia(): bool
    {
        return $this !== self::Text;
    }

    /**
     * The extension the media is stored under, or null for text.
     */
    public function extension(): ?string
    {
        return match ($this) {
            self::Image => 'jpg',
            self::Voice => 'm4a',
            self::Text => null,
        };
    }

    /**
     * The `Content-Type` the media is served with: JPEG for images (they are re-encoded), MP4 audio for voice notes
     * whatever container brand the recorder wrote. Null for text.
     */
    public function contentType(): ?string
    {
        return match ($this) {
            self::Image => 'image/jpeg',
            self::Voice => 'audio/mp4',
            self::Text => null,
        };
    }
}
