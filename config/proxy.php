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

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting Data Personal Warga
    |--------------------------------------------------------------------------
    |
    | Batas akses ketat untuk endpoint data personal (search-penduduk, surat-history,
    | surat-status, bantuan-sosial/check) untuk memitigasi enumerasi data kependudukan.
    |
    */

    'rate_limit_ip_max' => (int) env('PROXY_RATE_LIMIT_IP_MAX', 5),
    'rate_limit_ip_decay' => (int) env('PROXY_RATE_LIMIT_IP_DECAY', 60),

    'rate_limit_nik_max' => (int) env('PROXY_RATE_LIMIT_NIK_MAX', 10),
    'rate_limit_nik_decay' => (int) env('PROXY_RATE_LIMIT_NIK_DECAY', 3600),
];
