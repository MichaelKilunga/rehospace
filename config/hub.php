<?php

return [
    // Shared with the licence servers (rehopos.com, pillpointone.com): signs POST /api/leads/install.
    'webhook_secret' => env('HUB_WEBHOOK_SECRET'),

    // Owner's phone for alerts, daily summary and lead SMS (255XXXXXXXXX).
    'owner_phone' => env('HUB_OWNER_PHONE'),
    'owner_email' => env('HUB_OWNER_EMAIL', 'info@rehospace.com'),

    // PushSMS API used for every SMS the hub sends.
    'pushsms' => [
        'url' => env('PUSHSMS_API_URL', 'https://pushsms.rehospace.com/api/v1/send'),
        // A personal API key from the PushSMS dashboard (sent as X-API-KEY).
        'key' => env('PUSHSMS_API_KEY'),
        'sender' => env('PUSHSMS_SENDER', 'RehoSpace'),
    ],

    // Owner sign-in: a one-time code sent by SMS to owner_phone.
    'admin' => [
        'code_minutes' => 10,
        'max_tries' => 5,
    ],

    // TikTok (Login Kit + Content Posting API). "sandbox" until TikTok approves the app.
    'tiktok' => [
        'mode' => env('TIKTOK_MODE', 'sandbox'),
        'production' => ['key' => env('TIKTOK_CLIENT_KEY'), 'secret' => env('TIKTOK_CLIENT_SECRET')],
        'sandbox' => ['key' => env('TIKTOK_SANDBOX_CLIENT_KEY'), 'secret' => env('TIKTOK_SANDBOX_CLIENT_SECRET')],
        'scopes' => 'user.info.basic,video.publish',
        'max_upload_mb' => 64,
    ],

    'whatsapp_channel' => env('WHATSAPP_CHANNEL_URL'),

    // Installer files on Cloudflare R2 (S3 API). Signed links expire after this many minutes.
    'downloads_link_minutes' => (int) env('DOWNLOADS_LINK_MINUTES', 30),
    'r2' => [
        'account_id' => env('R2_ACCOUNT_ID'),
        'key' => env('R2_ACCESS_KEY_ID'),
        'secret' => env('R2_SECRET_ACCESS_KEY'),
        'bucket' => env('R2_DOWNLOADS_BUCKET', 'rehospace-downloads'),
        // Default: https://<account_id>.r2.cloudflarestorage.com
        'endpoint' => env('R2_ENDPOINT'),
    ],
];
