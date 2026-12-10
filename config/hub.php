<?php

return [
    // Shared with the licence servers (rehopos.com, pillpointone.com): signs POST /api/leads/install.
    'webhook_secret' => env('HUB_WEBHOOK_SECRET'),

    // Owner's phone for alerts, daily summary and lead SMS (255XXXXXXXXX).
    'owner_phone' => env('HUB_OWNER_PHONE'),
    'owner_email' => env('HUB_OWNER_EMAIL', 'info@rehospace.com'),

    // PushSMS API used for every SMS the hub sends.
    'pushsms' => [
        'url' => env('PUSHSMS_API_URL', 'https://pushsms.rehospace.com/api/v1/sms/send'),
        'key' => env('PUSHSMS_API_KEY'),
        'sender' => env('PUSHSMS_SENDER', 'RehoSpace'),
    ],

    // Installer files on Cloudflare R2 (S3 API). Signed links expire after this many minutes.
    'downloads_link_minutes' => (int) env('DOWNLOADS_LINK_MINUTES', 30),
];
