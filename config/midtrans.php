<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Midtrans Configuration
    |--------------------------------------------------------------------------
    | Seluruh kredensial dan mode dibaca dari environment. Jangan pernah
    | menulis Server Key secara langsung di controller, service, atau view.
    */

    'enabled' => (bool) env('MIDTRANS_ENABLED', false),

    'merchant_id' => env('MIDTRANS_MERCHANT_ID'),
    'client_key' => env('MIDTRANS_CLIENT_KEY'),
    'server_key' => env('MIDTRANS_SERVER_KEY'),

    'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),

    /*
    | URL diturunkan dari mode environment, bukan di-hardcode di view.
    | Saat sandbox aktif, snap.js otomatis mengarah ke app.sandbox.midtrans.com.
    */
    'snap_js_url' => env('MIDTRANS_IS_PRODUCTION', false)
        ? 'https://app.midtrans.com/snap/snap.js'
        : 'https://app.sandbox.midtrans.com/snap/snap.js',

    'snap_api_url' => env('MIDTRANS_IS_PRODUCTION', false)
        ? 'https://app.midtrans.com/snap/v1/transactions'
        : 'https://app.sandbox.midtrans.com/snap/v1/transactions',

    /*
    | Endpoint status transaksi dipakai sebagai fallback ketika webhook tidak
    | dapat menjangkau server (mis. pengembangan di localhost).
    */
    'status_api_url' => env('MIDTRANS_IS_PRODUCTION', false)
        ? 'https://api.midtrans.com/v2'
        : 'https://api.sandbox.midtrans.com/v2',

    'finish_redirect_url' => env('MIDTRANS_FINISH_REDIRECT_URL', env('APP_URL').'/pesanan/selesai'),

    'expiry_hours' => (int) env('MIDTRANS_EXPIRY_HOURS', 24),
    'timeout_seconds' => (int) env('MIDTRANS_TIMEOUT', 15),
    'log_channel' => env('MIDTRANS_LOG_CHANNEL', 'stack'),

];
