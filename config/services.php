<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Paymob card payments. The four secrets come from the environment, never from the code.
    // 'mock' turns on the test path that charges nothing (see App\Services\PaymentService).
    // Brevo transactional email over HTTPS (the free Render plan blocks SMTP ports).
    'brevo' => [
        'key' => env('BREVO_API_KEY'),
        // The sender Brevo accepts for this account. MAIL_FROM_ADDRESS wins when it is set.
        'sender' => env('MAIL_FROM_ADDRESS', 'aulagifts@gmail.com'),
    ],

    'paymob' => [
        'secret' => env('PAYMOB_SECRET_KEY'),
        'public' => env('PAYMOB_PUBLIC_KEY'),
        'integration' => env('PAYMOB_INTEGRATION_ID'),
        'hmac' => env('PAYMOB_HMAC_SECRET'),
        'currency' => env('PAYMOB_CURRENCY', 'EGP'),
        'base' => env('PAYMOB_BASE', 'https://accept.paymob.com'),
        'mock' => env('PAYMOB_MOCK'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
