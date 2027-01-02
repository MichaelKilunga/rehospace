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

    // Owner sign-in: email + password or an SMS code; optional authenticator-app second step.
    'admin' => [
        'code_minutes' => 10,
        'max_tries' => 5,                // wrong passwords per IP per 15 min
        'global_password_failures' => 20, // from all IPs per hour, then password sign-in locks for 1 h
        'sms_codes_per_hour' => 6,       // SMS sign-in codes from all IPs (protects SMS credit)
        'session_hours' => 12,           // a sign-in lasts at most this long
    ],

    // RehoSpace accounts (customers) and "Sign in with RehoSpace" for our apps.
    'accounts' => [
        'codes_per_hour' => 120,     // sign-in codes from everyone together (protects SMS credit)
        'remember_days' => 30,       // "keep me signed in" on the customer's phone
    ],

    // Familia ya RehoSpace (subscribers): limits for confirmation codes and messages.
    'subscribers' => [
        'codes_per_hour' => 60,      // join/stop codes from everyone together (protects SMS credit)
        'send_per_minute' => 60,     // message SMS sent per minute by hub:send-messages
        'daily_limit' => 1000,       // default most message SMS per day; the owner can change it in the admin
        'staff_alert_over' => 50,    // SMS the owner when staff send a message to more people than this
        'max_parts' => 3,             // longest message, in SMS parts, stop line included
    ],

    // Email to Familia members: the server's own mail program, which signs for rehospace.com.
    'mail' => [
        'mailer' => env('HUB_MAILER', env('APP_ENV') === 'production' ? 'sendmail' : 'log'),
        'from' => 'noreply@rehospace.com',
        'name' => 'RehoSpace',
        'reply_to' => 'support@rehospace.com',
        'send_per_minute' => 20,
        'confirms_per_hour' => 60,   // "confirm your email" links from everyone together
        'daily_limit' => 300,        // default most message emails per day; the owner can change it in the admin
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

    // Meta: Facebook Page + the Instagram business account linked to it.
    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'graph' => env('META_GRAPH_VERSION', 'v23.0'),
        // Facebook Login for Business uses a configuration id instead of scopes, when one is set.
        'config_id' => env('META_LOGIN_CONFIG_ID'),
        'scopes' => 'pages_show_list,pages_read_engagement,pages_manage_posts,business_management,instagram_basic,instagram_content_publish',
    ],

    // LinkedIn: the owner's personal profile (company page needs the Community Management API later).
    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'scopes' => 'openid profile w_member_social',
        // YYYYMM; LinkedIn supports each version for about a year.
        'version' => env('LINKEDIN_VERSION', '202611'),
    ],

    // Pinterest API v5. sandbox while the app has Trial access (pins only the owner sees).
    'pinterest' => [
        'app_id' => env('PINTEREST_APP_ID'),
        'app_secret' => env('PINTEREST_APP_SECRET'),
        'mode' => env('PINTEREST_MODE', 'sandbox'),
        'scopes' => 'boards:read,boards:write,pins:read,pins:write,user_accounts:read',
    ],

    // Google Business Profile (RehoSpace's own profile). Posting works only after Google approves
    // Business Profile API access for the project; the OAuth client is a "Web application" client.
    // Central payments: where to tell each app "check payment X now" (signed POST {reference, status}).
    'payments' => [
        'apps' => [
            'rehopos' => env('HUB_PAY_NOTIFY_REHOPOS', 'https://rehopos.com/api/hub/payments/notify'),
            'pillpointone' => env('HUB_PAY_NOTIFY_PILLPOINTONE', 'https://pillpointone.com/api/hub/payments/notify'),
            'pushsms' => env('HUB_PAY_NOTIFY_PUSHSMS', 'https://pushsms.rehospace.com/api/hub/payments/notify'),
            'daycare' => env('HUB_PAY_NOTIFY_DAYCARE', 'https://daycare.rehospace.com/api/hub/payments/notify'),
            'pango' => env('HUB_PAY_NOTIFY_PANGO', 'https://pango.rehospace.com/api/hub/payments/notify'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'scopes' => 'https://www.googleapis.com/auth/business.manage',
    ],

    // Auto-poster: retry delays in minutes; after the last one the owner gets an SMS.
    'poster' => [
        'retry_minutes' => [5, 15, 60],
        // Platforms posted by hand from /admin/today (no API, or not approved yet).
        // TikTok posts by itself when the tiktok_auto switch is on and the owner saved their choices.
        'manual' => ['whatsapp', 'threads'],
    ],

    // Puts music into videos before they are posted (App\Services\Music).
    'ffmpeg' => env('FFMPEG_PATH', 'ffmpeg'),

    // The RehoPOS phone app is handed out by rehopos.com itself
    'rehopos_app_url' => env('REHOPOS_APP_URL', 'https://rehopos.com/app'),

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

    // Read-only server snapshot written every 5 min by /usr/local/sbin/rehospace-status (root) for /admin/server.
    'server_status' => env('HUB_SERVER_STATUS', '/var/lib/rehospace-status/status.json'),
];
