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

    // SMS_DRIVER=esms. Chaves esms_live_ enviam de verdade; esms_test_ não enviam nem cobram.
    'esms' => [
        'key' => env('ESMS_API_KEY'),
        'base_url' => env('ESMS_BASE_URL', 'https://sms.esmsafrica.io'),
        'sender_id' => env('ESMS_SENDER_ID'),
    ],

    // SMS_DRIVER=mozesms. Chave e segredo no painel da MozeSMS; nunca no repositório.
    'mozesms' => [
        'key' => env('MOZESMS_API_KEY'),
        'secret' => env('MOZESMS_API_SECRET'),
        'base_url' => env('MOZESMS_BASE_URL', 'https://api.mozesms.com'),
        'sender_id' => env('MOZESMS_SENDER_ID'),
    ],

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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
