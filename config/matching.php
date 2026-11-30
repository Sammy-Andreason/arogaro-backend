<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Match score weights
    |--------------------------------------------------------------------------
    |
    | Points each signal contributes to the 0-100 match score. These are the
    | defaults; staff can override them from the panel, which stores the
    | override in the settings table under the "match_weights" key.
    |
    */

    'weights' => [
        'purpose' => 30,
        'interests' => 25,
        'language' => 15,
        'dzongkhag' => 15,
        'age' => 10,
        'qualification' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Score boosts
    |--------------------------------------------------------------------------
    |
    | Small extra points for recently active and verified profiles. The final
    | score is still capped at 100.
    |
    */

    'boosts' => [
        'recently_active' => 3,
        'recently_active_days' => 3,
        'verified' => 2,
    ],

];
