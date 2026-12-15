<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    // Page de statut publique (Uptime Kuma). url : l'adresse publique, pour
    // les liens. api_url : l'adresse lue par le serveur, interne si possible
    // (http://127.0.0.1:3001). Vide : la page Monitoring le dit, sans erreur.
    'status_page' => [
        'url' => env('STATUS_PAGE_URL'),
        'api_url' => env('STATUS_PAGE_API_URL'),
        'slug' => env('STATUS_PAGE_SLUG', 'meriz'),
    ],

    // Page Ko-fi de Meriz. token : le jeton de vérification affiché dans
    // Ko-fi, Réglages > API > Webhooks. Vide : le webhook refuse tout.
    'kofi' => [
        'token' => env('KOFI_VERIFICATION_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
