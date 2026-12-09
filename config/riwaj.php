<?php

return [
    'contact' => [
        'address' => env('RIWAJ_CONTACT_ADDRESS', 'Plot 42, Main Boulevard, Gulberg III, Lahore, Pakistan'),
        'telephone' => env('RIWAJ_CONTACT_PHONE', '+92 42 35789000'),
        // Set this to the verified business inbox for the deployed site.
        'email' => env('RIWAJ_CONTACT_EMAIL', 'inquiries@riwajgrand.com'),
    ],

    // Only verified profiles owned by Riwaj Grand belong here. Leave empty
    // rather than linking unrelated businesses that share the word "Riwaj".
    'same_as' => array_values(array_filter([
        env('RIWAJ_SOCIAL_FACEBOOK'),
        env('RIWAJ_SOCIAL_INSTAGRAM'),
        env('RIWAJ_SOCIAL_LINKEDIN'),
        env('RIWAJ_SOCIAL_YOUTUBE'),
        env('RIWAJ_SOCIAL_TIKTOK'),
    ])),
];
