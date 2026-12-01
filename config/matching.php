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

    /*
    |--------------------------------------------------------------------------
    | Deck size
    |--------------------------------------------------------------------------
    |
    | candidate_pool is how many of the most recently active members who pass
    | the hard filters get scored per request. per_page is the default deck page
    | size and max_per_page the largest a client may ask for.
    |
    */

    'candidate_pool' => 500,
    'per_page' => 20,
    'max_per_page' => 50,

];
