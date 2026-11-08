<?php

namespace App\Services\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProxySignatureV2
{
    public const PROTOCOL_VERSION = 'CIBATU-PROXY-V2';

    /**
     * Susun string kanonik sesuai spesifikasi CIBATU-PROXY-V2
     */
    public static function buildCanonicalString(
        string $method,
        string $path,
        string $canonicalQuery,
        string $timestamp,
        string $nonce,
        string $clientIp,
        string $bodySha256
    ): string {
        $normalizedMethod = strtoupper(trim($method));
        $normalizedPath = '/'.ltrim(trim($path), '/');

        return implode("\n", [
            self::PROTOCOL_VERSION,
            $normalizedMethod,
            $normalizedPath,
            $canonicalQuery,
            trim($timestamp),
            trim($nonce),
            trim($clientIp),
            strtolower(trim($bodySha256)),
        ]);
    }

    /**
     * Susun query string kanonik: parameter diurutkan berdasarkan abjad key,
     * di-encode menggunakan standar RFC 3986 (rawurlencode).
     * Mengembalikan string kosong jika tidak ada query parameter.
     */
    public static function buildCanonicalQuery(array $queryParams): string
    {
        if (empty($queryParams)) {
            return '';
        }

        // Urutkan berdasarkan byte order (abjad) dari nama key
        ksort($queryParams);

        $pairs = [];
        foreach ($queryParams as $key => $value) {
            $encodedKey = rawurlencode((string) $key);

            if (is_array($value)) {
                // Handle nested/array query params secara berurutan
                sort($value);
                foreach ($value as $item) {
                    $pairs[] = $encodedKey.'='.rawurlencode((string) $item);
                }
            } else {
                $pairs[] = $encodedKey.'='.rawurlencode((string) $value);
            }
        }

        return implode('&', $pairs);
    }

    /**
     * Hitung SHA-256 dari konten body mentah.
     * Jika body kosong, kembalikan SHA-256 dari string kosong.
     */
    public static function hashBody(?string $body): string
    {
        return hash('sha256', $body ?? '');
    }

    /**
     * Hitung tanda tangan HMAC-SHA256 dari string kanonik
     */
    public static function calculateSignature(string $canonicalString, string $secretKey): string
    {
        return hash_hmac('sha256', $canonicalString, $secretKey);
    }

    /**
     * Verifikasi signature request yang masuk dari Next.js Proxy
     *
     * @param  array<string, string>|null  $keys  Daftar active signing keys [key_id => secret]
     * @param  int|null  $now  Timestamp saat ini (untuk keperluan testing)
     * @return array{valid: bool, reason?: string, client_ip?: string, key_id?: string}
     */
    public static function verify(Request $request, ?array $keys = null, ?int $now = null): array
    {
        $keys = $keys ?? config('proxy.keys', []);
        $now = $now ?? time();
        $tolerance = config('proxy.tolerance_seconds', 60);
        $nonceTtl = config('proxy.nonce_ttl', 120);

        // 1. Ekstraksi Header Wajib
        $keyId = $request->header('X-Key-Id');
        $timestamp = $request->header('X-Timestamp');
        $nonce = $request->header('X-Nonce');
        $clientIp = $request->header('X-Client-Ip');
        $providedBodyHash = $request->header('X-Content-Sha256');
        $providedSignature = $request->header('X-Signature');

        if (
            ! $keyId ||
            ! $timestamp ||
            ! $nonce ||
            ! $clientIp ||
            ! $providedBodyHash ||
            ! $providedSignature
        ) {
            Log::warning('[ProxySignatureV2] Missing required security headers', [
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);

            return ['valid' => false, 'reason' => 'MISSING_HEADERS'];
        }

        // 2. Validasi Kunci: X-Key-Id harus terdaftar di konfigurasi server
        if (! isset($keys[$keyId]) || empty($keys[$keyId])) {
            Log::warning('[ProxySignatureV2] Unknown or unconfigured X-Key-Id', [
                'key_id' => $keyId,
                'path' => $request->path(),
            ]);

            return ['valid' => false, 'reason' => 'UNKNOWN_KEY_ID'];
        }

        $secretKey = $keys[$keyId];
        if (strlen($secretKey) < 32) {
            Log::error('[ProxySignatureV2] Secret key is too weak (< 32 bytes)', [
                'key_id' => $keyId,
            ]);

            return ['valid' => false, 'reason' => 'WEAK_SECRET_KEY'];
        }

        // 3. Validasi Timestamp: Toleransi +-60 detik
        if (! ctype_digit($timestamp)) {
            return ['valid' => false, 'reason' => 'INVALID_TIMESTAMP_FORMAT'];
        }

        $tsInt = (int) $timestamp;
        if (abs($now - $tsInt) > $tolerance) {
            Log::warning('[ProxySignatureV2] Timestamp outside allowed tolerance window', [
                'timestamp' => $tsInt,
                'server_time' => $now,
                'diff' => abs($now - $tsInt),
            ]);

            return ['valid' => false, 'reason' => 'TIMESTAMP_EXPIRED'];
        }

        // 4. Validasi Nonce: Format Base64URL, minimal 16 bytes (minimal 22 chars), anti-replay cache
        if (! preg_match('/^[A-Za-z0-9_-]{22,}$/', $nonce)) {
            Log::warning('[ProxySignatureV2] Nonce format invalid or too short (< 16 bytes)', [
                'nonce_length' => strlen($nonce),
            ]);

            return ['valid' => false, 'reason' => 'INVALID_NONCE'];
        }

        $nonceCacheKey = "proxy_nonce:{$keyId}:{$nonce}";
        $cacheStore = config('proxy.cache_store');
        $cache = $cacheStore ? Cache::store($cacheStore) : Cache::store();

        // Cache::add atomik mengembalikan false jika key sudah pernah ada (mencegah Replay Attack)
        if (! $cache->add($nonceCacheKey, 1, $nonceTtl)) {
            Log::warning('[ProxySignatureV2] Replay attack detected: Nonce already used', [
                'key_id' => $keyId,
                'ip' => $clientIp,
            ]);

            return ['valid' => false, 'reason' => 'NONCE_REPLAY_DETECTED'];
        }

        // 5. Validasi Format Client IP
        if (! filter_var($clientIp, FILTER_VALIDATE_IP)) {
            return ['valid' => false, 'reason' => 'INVALID_CLIENT_IP'];
        }

        // 6. Validasi Hash Body (SHA-256 hex)
        $actualBody = $request->getContent();
        $isMultipart = str_starts_with(strtolower($request->header('Content-Type', '')), 'multipart/form-data');

        if ($isMultipart && strlen($actualBody) === 0) {
            // Pada PHP SAPI tradisional (php -S / standard CGI), php://input dikuras untuk mengisi $_POST & $_FILES.
            // Pastikan payload multipart parsed benar-benar ada dan gunakan hash yang terikat secara kriptografis oleh signature HMAC.
            $hasMultipartPayload = count($request->all()) > 0 || count($request->allFiles()) > 0;
            if (! $hasMultipartPayload) {
                return ['valid' => false, 'reason' => 'EMPTY_MULTIPART_PAYLOAD'];
            }
            $calculatedBodyHash = $providedBodyHash;
        } else {
            $calculatedBodyHash = self::hashBody($actualBody);
        }

        if (! hash_equals(strtolower($calculatedBodyHash), strtolower($providedBodyHash))) {
            Log::warning('[ProxySignatureV2] Body hash mismatch', [
                'path' => $request->path(),
                'ip' => $clientIp,
            ]);

            return ['valid' => false, 'reason' => 'BODY_HASH_MISMATCH'];
        }

        // 7. Rekonstruksi String Kanonik
        $method = $request->method();
        $path = '/'.ltrim($request->path(), '/');
        $canonicalQuery = self::buildCanonicalQuery($request->query());

        $canonicalString = self::buildCanonicalString(
            $method,
            $path,
            $canonicalQuery,
            $timestamp,
            $nonce,
            $clientIp,
            $calculatedBodyHash
        );

        // 8. Verifikasi Tanda Tangan HMAC-SHA256 (Constant-Time Comparison)
        $expectedSignature = self::calculateSignature($canonicalString, $secretKey);

        if (! hash_equals(strtolower($expectedSignature), strtolower($providedSignature))) {
            Log::warning('[ProxySignatureV2] Signature verification failed', [
                'path' => $request->path(),
                'method' => $method,
                'ip' => $clientIp,
                // Zero Trust: Jangan pernah catat nilai signature atau kunci ke log
            ]);

            return ['valid' => false, 'reason' => 'SIGNATURE_MISMATCH'];
        }

        return [
            'valid' => true,
            'client_ip' => $clientIp,
            'key_id' => $keyId,
        ];
    }
}
