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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    // « Mon Wi-Fi » : passerelle posée sur le serveur RADIUS (guide brancher-le-wifi).
    // Le jeton est un secret du serveur : dans le .env, jamais dans le dépôt.
    'wifi' => [
        'url' => env('WIFI_PASSERELLE_URL'),
        'jeton' => env('WIFI_PASSERELLE_JETON'),
        // Certificat à approuver si la passerelle a une autorité privée (chemin d'un fichier .pem).
        'certificat' => env('WIFI_PASSERELLE_CERTIFICAT'),
        // Dossier des totaux écrits par les collecteurs UniFi et routeur (unifi.json, router.json).
        'stats' => env('WIFI_STATS_DOSSIER'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
