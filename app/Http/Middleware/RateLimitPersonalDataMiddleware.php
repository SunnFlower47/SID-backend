<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class RateLimitPersonalDataMiddleware
{
    /**
     * Handle an incoming request.
     * Throttle ketat per-IP (terverifikasi X-Client-Ip) dan per-NIK (hash SHA-256) untuk endpoint data personal.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // IP Klien diambil dari atribut yang telah divalidasi oleh ValidateProxySignatureV2
        $clientIp = $request->attributes->get('proxy_client_ip') ?? $request->ip();

        // Identifikasi endpoint untuk limit granular
        $path = trim($request->path(), '/');
        // Normalisasi path jika melalui proxy (/api/proxy/v1/... atau /api/v1/...)
        $endpointKey = preg_replace('#^api/(proxy/v1|v1)/#', '', $path);

        $endpointConfig = config("proxy.rate_limits.{$endpointKey}", []);

        // 1. Rate Limiting per IP
        $ipLimiterKey = 'personal_data_ip:'.md5($clientIp).':'.$endpointKey;
        $maxIpAttempts = (int) ($endpointConfig['ip_max'] ?? config('proxy.rate_limit_ip_max', 30));
        $ipDecaySeconds = (int) config('proxy.rate_limit_ip_decay', 60);

        if (RateLimiter::tooManyAttempts($ipLimiterKey, $maxIpAttempts)) {
            $seconds = RateLimiter::availableIn($ipLimiterKey);

            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak permintaan. Silakan tunggu beberapa saat.',
                'retry_after' => $seconds,
            ], 429)->header('Retry-After', (string) $seconds);
        }

        RateLimiter::hit($ipLimiterKey, $ipDecaySeconds);

        // Validasi rahasia server untuk rate limit (fail-closed jika kosong atau < 32 karakter, tanpa hardcoded fallback)
        $nikSecret = $this->getNikRateLimitSecret();

        // 2. Rate Limiting per NIK (kunci cache menggunakan HMAC-SHA256 dari NIK dengan rahasia server)
        $nik = $request->input('nik');
        $cleanNik = null;
        $nikHmac = null;
        $failedLimiterKey = null;
        $successLimiterKey = null;
        $nikDecaySeconds = (int) config('proxy.rate_limit_nik_decay', 3600);

        if ($nik && is_string($nik)) {
            $trimmed = trim($nik);
            if (strlen($trimmed) === 16 && ctype_digit($trimmed)) {
                $cleanNik = $trimmed;
                $nikHmac = hash_hmac('sha256', $cleanNik, $nikSecret);
            }
        }

        if ($nikHmac) {
            $failedLimiterKey = 'personal_data_nik_failed:'.$nikHmac;
            $successLimiterKey = 'personal_data_nik_success:'.$nikHmac;

            $maxNikFailed = (int) ($endpointConfig['nik_failed_max'] ?? config('proxy.rate_limit_nik_failed_max', config('proxy.rate_limit_nik_max', 10)));
            $maxNikSuccess = (int) ($endpointConfig['nik_success_max'] ?? config('proxy.rate_limit_nik_success_max', 60));

            // Cek apakah batas percobaan gagal telah tercapai
            if (RateLimiter::tooManyAttempts($failedLimiterKey, $maxNikFailed)) {
                $seconds = RateLimiter::availableIn($failedLimiterKey);

                return response()->json([
                    'success' => false,
                    'message' => 'Batas percobaan gagal untuk identitas ini telah tercapai. Silakan coba kembali nanti.',
                    'retry_after' => $seconds,
                ], 429)->header('Retry-After', (string) $seconds);
            }

            // Cek apakah batas percobaan sukses telah tercapai
            if (RateLimiter::tooManyAttempts($successLimiterKey, $maxNikSuccess)) {
                $seconds = RateLimiter::availableIn($successLimiterKey);

                return response()->json([
                    'success' => false,
                    'message' => 'Batas pengecekan data untuk identitas ini telah tercapai. Silakan coba kembali nanti.',
                    'retry_after' => $seconds,
                ], 429)->header('Retry-After', (string) $seconds);
            }
        }

        $response = $next($request);

        // Evaluasi respon jika request memiliki identitas NIK
        if ($nikHmac && $failedLimiterKey && $successLimiterKey) {
            $statusCode = $response->getStatusCode();
            $isFailed = false;

            if ($statusCode >= 400) {
                $isFailed = true;
            } elseif ($response instanceof JsonResponse) {
                $data = $response->getData(true);
                if (is_array($data) && isset($data['success']) && $data['success'] === false) {
                    $isFailed = true;
                }
            }

            if ($isFailed) {
                RateLimiter::hit($failedLimiterKey, $nikDecaySeconds);
            } else {
                RateLimiter::hit($successLimiterKey, $nikDecaySeconds);
            }
        }

        return $response;
    }

    /**
     * Resolves and validates the HMAC secret key for NIK rate limiting.
     *
     * @throws \RuntimeException
     */
    protected function getNikRateLimitSecret(): string
    {
        $customSecret = config('proxy.rate_limit_nik_secret');
        if (! empty($customSecret)) {
            if (! is_string($customSecret) || strlen($customSecret) < 32) {
                throw new \RuntimeException('Konfigurasi PROXY_RATE_LIMIT_NIK_SECRET tidak valid atau kurang dari 32 karakter.');
            }

            return $customSecret;
        }

        $appKey = config('app.key');
        if (! $appKey || ! is_string($appKey) || strlen($appKey) < 32) {
            throw new \RuntimeException('Kunci enkripsi aplikasi (app.key) tidak valid atau kurang dari 32 karakter untuk hashing NIK.');
        }

        return $appKey;
    }
}
