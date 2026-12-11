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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'firebase' => [
        'enabled' => filter_var(env('FIREBASE_GOOGLE_AUTH_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'project_id' => env('FIREBASE_PROJECT_ID'),
        // Public web client config (returned by GET /auth/firebase/config ONLY when enabled; NEVER contains secrets).
        'web' => [
            'api_key' => env('FIREBASE_WEB_API_KEY'),
            'auth_domain' => env('FIREBASE_WEB_AUTH_DOMAIN'),
            'project_id' => env('FIREBASE_PROJECT_ID'),
            'app_id' => env('FIREBASE_WEB_APP_ID'),
        ],
        // Optional private service account JSON file path (MUST live outside public/ webroot; NEVER exposed to client).
        'credentials_path' => env('FIREBASE_CREDENTIALS'),
        'check_revoked' => filter_var(env('FIREBASE_CHECK_REVOKED', false), FILTER_VALIDATE_BOOLEAN),
        'clock_leeway_seconds' => (int) env('FIREBASE_CLOCK_LEEWAY_SECONDS', 60),
    ],

    'n8n_chatbot' => [
        'enabled' => filter_var(env('N8N_CHATBOT_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'webhook_url' => trim((string) env('N8N_WEBHOOK_URL', '')),
        'method' => strtoupper(trim((string) env('N8N_WEBHOOK_METHOD', 'POST'))),
        'auth_header' => trim((string) env('N8N_WEBHOOK_AUTH_HEADER', 'X-N8N-Webhook-Secret')),
        'auth_token' => (string) env('N8N_WEBHOOK_AUTH_TOKEN', ''),
        'timeout_seconds' => max(5, min(60, (int) env('N8N_WEBHOOK_TIMEOUT_SECONDS', 25))),
        'title' => (string) env('N8N_CHATBOT_TITLE', 'Trợ lý Kỹ thuật ElecWeb AI'),
        'welcome_message' => (string) env(
            'N8N_CHATBOT_WELCOME',
            'Xin chào! Tôi là trợ lý AI của ElecWeb HUIT. Bạn cần tra cứu mã linh kiện (MPN), tìm linh kiện thay thế, kiểm tra tồn kho hay hỗ trợ đơn hàng?'
        ),
    ],

];
