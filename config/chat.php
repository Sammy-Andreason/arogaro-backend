<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Message limits
    |--------------------------------------------------------------------------
    |
    | The longest text message, and how many messages one member can send per
    | minute. Image and voice sends also count against the media limit.
    |
    */

    'message_max_length' => 2000,

    'messages_per_minute' => 60,

    'media_messages_per_minute' => 20,

    /*
    |--------------------------------------------------------------------------
    | Reading conversations
    |--------------------------------------------------------------------------
    |
    | How many list, mark-read and media requests one member can make per
    | minute, and how many messages a page holds by default and at most.
    |
    */

    'chat_reads_per_minute' => 240,

    'per_page' => 30,

    'max_per_page' => 50,

    /*
    |--------------------------------------------------------------------------
    | Staff
    |--------------------------------------------------------------------------
    |
    | How many of the latest messages between the two members a report's page
    | shows to staff.
    |
    */

    'report_conversation_length' => 100,

    /*
    |--------------------------------------------------------------------------
    | Images
    |--------------------------------------------------------------------------
    |
    | The largest upload accepted (in kilobytes and in pixels a side, as for
    | profile photos), and how images are stored: re-encoded to JPEG at this
    | quality with the longest side at most this many pixels.
    |
    */

    'image_max_kilobytes' => 8192,

    'image_max_side' => 4096,

    'image_stored_max_side' => 1600,

    'image_jpeg_quality' => 85,

    /*
    |--------------------------------------------------------------------------
    | Voice notes
    |--------------------------------------------------------------------------
    |
    | The largest voice note accepted, its longest duration in seconds, and
    | the MIME types detected from the bytes of an AAC recording in an MP4
    | container (.m4a), which iOS and Android both record natively. Raw AAC
    | without the container is refused: it would be served as audio/mp4.
    |
    */

    'voice_max_kilobytes' => 3072,

    'voice_max_seconds' => 120,

    'voice_mime_types' => ['audio/x-m4a', 'audio/mp4', 'video/mp4'],

];
