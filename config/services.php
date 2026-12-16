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

    // Live USD → EGP rate (App\Services\CurrencyService). ExchangeRate-API: without a key the free open endpoint
    // (open.er-api.com, updated daily, no sign-up); with a key from exchangerate-api.com its v6 API.
    'exchange_rate' => [
        'key' => env('EXCHANGE_RATE_API_KEY'),
        'timeout' => (int) env('EXCHANGE_RATE_TIMEOUT', 5),
        'cache_hours' => (int) env('EXCHANGE_RATE_CACHE_HOURS', 12),
        // After a failed fetch, wait this long before trying again (the fallback rate is used meanwhile)
        'retry_minutes' => 15,
    ],

    // Online payment (step 63, App\Services\EasyKash): EasyKash Direct Pay (hosted payment page). The three values
    // come from EasyKash → Integration Settings (easykash.net/seller/cash-api), where the callback URL is set to
    // https://<site>/payments/easykash/callback. Without api_key and hmac_secret online payment is off: the site works
    // as before (the team collects payment offline) and no "Pay now" button is shown.
    'easykash' => [
        'api_key' => env('EASYKASH_API_KEY'),
        'hmac_secret' => env('EASYKASH_HMAC_SECRET'),
        'base_url' => env('EASYKASH_BASE_URL', 'https://back.easykash.net'),
        // EasyKash payment options shown on its page (empty: every option enabled on the account). 2 = cards,
        // 4 = mobile wallets, 6 = Meeza, 31 = Apple Pay; cash vouchers (1 Aman, 5 Fawry) can take hours to be paid.
        'payment_options' => array_values(array_filter(array_map('intval', explode(',', (string) env('EASYKASH_PAYMENT_OPTIONS', '2,4,6,31'))))),
        // Hours a cash voucher (Aman / Fawry) stays payable, when those options are on
        'cash_expiry_hours' => (int) env('EASYKASH_CASH_EXPIRY', 12),
        // Put in front of every customerReference, so two sites (staging, live) on one EasyKash account never clash
        'reference_prefix' => env('EASYKASH_REFERENCE_PREFIX', ''),
        'timeout' => (int) env('EASYKASH_TIMEOUT', 15),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
