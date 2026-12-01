<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Member profile limits
    |--------------------------------------------------------------------------
    |
    | Age, photo and text limits enforced when a member edits their profile.
    |
    */

    // Youngest age a member may be.
    'minimum_age' => 18,

    // Highest age a preference may name, and the oldest birthday accepted.
    'maximum_age' => 100,

    // Most photos one member may keep.
    'max_photos' => 6,

    // Largest accepted photo upload, in kilobytes.
    'photo_max_kilobytes' => 8192,

    // Shortest side a photo must have, in pixels.
    'photo_min_side' => 400,

    // Largest accepted upload width or height, in pixels.
    'photo_max_side' => 4096,

    // Longest side after re-encoding, in pixels.
    'photo_stored_max_side' => 1600,

    // JPEG quality used when re-encoding photos.
    'photo_jpeg_quality' => 85,

    // Most interests one member may pick.
    'max_interests' => 10,

    // Longest bio, in characters.
    'bio_max_length' => 500,

    // Photo uploads one member may make per minute.
    'photo_uploads_per_minute' => 10,

];
