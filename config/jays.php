<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    'password' => [
        'min_length' => 10,
        'max_length' => 72,
        'email_max_failures' => 5,
        'ip_max_failures' => 20,
        'decay_minutes' => 15,
    ],

    'otp' => [
        'ttl_seconds' => env('OTP_TTL_SECONDS', 600),
        'max_attempts' => env('OTP_MAX_ATTEMPTS', 5),
        'resend_seconds' => env('OTP_RESEND_SECONDS', 60),
        'max_requests_per_hour' => 5,
    ],

    'invitation' => [
        'valid_days' => 7,
    ],

    'defaults' => [
        'target_homes' => 10,
        'calendar_stale_days' => 14,
        'retention_months' => 24,
        'score_approve' => 24,
        'score_conditional' => 18,
        'score_defer' => 12,
        'guest_features_enabled' => false,
        'whatsapp_nudge_template' => 'Dear {name}, you have an update from JAYS Homestays. Please check your email (and spam folder) or sign in to the host portal. Thank you.',
    ],

    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER', 'manual'),
    ],

    'property_types' => [
        'home_stay'   => ['Private room', 'Guest wing', 'Annex', 'Family apartment'],
        'farm_stay'   => ['Farmhouse', 'Cottage', 'Cabin', 'Rural home'],
        'guest_house' => ['Entire house', 'Managed guesthouse', 'Small lodge'],
    ],

    'categories' => [
        'home_stay'   => 'Home-Stay',
        'farm_stay'   => 'Farm-Stay',
        'guest_house' => 'Guest-House',
    ],
];
