<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Proxy Signature V2 Configuration
    |--------------------------------------------------------------------------
    |
    | Kunci rahasia bersama (Shared Secret) antara frontend Next.js dan backend Laravel.
    | Digunakan untuk menandatangani (HMAC-SHA256) request proxy internal.
    | Mendukung multi-key rotation via header X-Key-Id.
    |
    */

    'default_key_id' => env('PROXY_KEY_ID', 'v1'),

    'keys' => (function () {
        $keysJson = env('PROXY_SIGNING_KEYS');
        if ($keysJson) {
            $decoded = json_decode($keysJson, true);
            if (is_array($decoded) && ! empty($decoded)) {
                return $decoded;
            }
        }

        $singleKey = env('PROXY_SIGNING_KEY');
        if ($singleKey) {
            return [
                env('PROXY_KEY_ID', 'v1') => $singleKey,
            ];
        }

        return [];
    })(),

    'tolerance_seconds' => (int) env('PROXY_SIGNATURE_TOLERANCE', 60),

    'nonce_ttl' => (int) env('PROXY_NONCE_TTL', 120),

    // Driver cache untuk anti-replay nonce (wajib atomik, default: database atau redis)
    'cache_store' => env('PROXY_CACHE_STORE', env('CACHE_STORE', 'database')),

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting Data Personal Warga
    |--------------------------------------------------------------------------
    |
    | Batas akses ketat untuk endpoint data personal (search-penduduk, surat-history,
    | surat-status, bantuan-sosial/check) untuk memitigasi enumerasi data kependudukan.
    |
    */

    'rate_limit_ip_max' => (int) env('PROXY_RATE_LIMIT_IP_MAX', 30),
    'rate_limit_ip_decay' => (int) env('PROXY_RATE_LIMIT_IP_DECAY', 60),

    // Rahasia HMAC untuk hashing NIK pada rate limiting (opsional, fallback ke APP_KEY)
    'rate_limit_nik_secret' => env('PROXY_RATE_LIMIT_NIK_SECRET', null),

    // Pemisahan counter gagal vs sukses per NIK
    'rate_limit_nik_max' => (int) env('PROXY_RATE_LIMIT_NIK_MAX', 10), // Deprecated alias
    'rate_limit_nik_failed_max' => (int) env('PROXY_RATE_LIMIT_NIK_FAILED_MAX', 10),
    'rate_limit_nik_success_max' => (int) env('PROXY_RATE_LIMIT_NIK_SUCCESS_MAX', 60),
    'rate_limit_nik_decay' => (int) env('PROXY_RATE_LIMIT_NIK_DECAY', 3600),

    // Konfigurasi granular per endpoint personal
    'rate_limits' => [
        'search-penduduk' => [
            'ip_max' => (int) env('RATE_LIMIT_SEARCH_PENDUDUK_IP_MAX', 15),
            'nik_failed_max' => (int) env('RATE_LIMIT_SEARCH_PENDUDUK_NIK_FAILED_MAX', 10),
            'nik_success_max' => (int) env('RATE_LIMIT_SEARCH_PENDUDUK_NIK_SUCCESS_MAX', 60),
        ],
        'bantuan-sosial/check' => [
            'ip_max' => (int) env('RATE_LIMIT_BANSOS_CHECK_IP_MAX', 15),
            'nik_failed_max' => (int) env('RATE_LIMIT_BANSOS_CHECK_NIK_FAILED_MAX', 10),
            'nik_success_max' => (int) env('RATE_LIMIT_BANSOS_CHECK_NIK_SUCCESS_MAX', 60),
        ],
        'surat-status' => [
            'ip_max' => (int) env('RATE_LIMIT_SURAT_STATUS_IP_MAX', 30),
            'nik_failed_max' => (int) env('RATE_LIMIT_SURAT_STATUS_NIK_FAILED_MAX', 10),
            'nik_success_max' => (int) env('RATE_LIMIT_SURAT_STATUS_NIK_SUCCESS_MAX', 60),
        ],
        'surat-history' => [
            'ip_max' => (int) env('RATE_LIMIT_SURAT_HISTORY_IP_MAX', 15),
            'nik_failed_max' => (int) env('RATE_LIMIT_SURAT_HISTORY_NIK_FAILED_MAX', 10),
            'nik_success_max' => (int) env('RATE_LIMIT_SURAT_HISTORY_NIK_SUCCESS_MAX', 60),
        ],
    ],
];
