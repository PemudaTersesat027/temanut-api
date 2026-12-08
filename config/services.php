<?php

return [
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'prompt_version' => 'v1',
        'user_daily_limit' => (int) env('AI_USER_DAILY_LIMIT', 5),
        'global_daily_limit' => (int) env('AI_GLOBAL_DAILY_LIMIT', 500),
        'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 500),
        'input_cost_per_million' => env('AI_INPUT_COST_PER_MILLION'),
        'output_cost_per_million' => env('AI_OUTPUT_COST_PER_MILLION'),
    ],
    'uploads' => [
        'disk' => env('UPLOAD_DISK', 'local'),
        'max_kb' => (int) env('UPLOAD_MAX_KB', 10240),
        'quota_bytes' => (int) env('UPLOAD_QUOTA_BYTES', 104857600),
    ],
    'password_reset' => [
        'url' => env('PASSWORD_RESET_URL'),
    ],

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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
