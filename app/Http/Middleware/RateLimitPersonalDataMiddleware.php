<?php

namespace App\Http\Middleware;

use Closure;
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

        // 2. Rate Limiting per NIK (kunci cache menggunakan SHA-256 hash dari NIK)
        $nik = $request->input('nik');
        if ($nik && is_string($nik)) {
            $cleanNik = trim($nik);
            if (strlen($cleanNik) === 16 && ctype_digit($cleanNik)) {
                $nikHash = hash('sha256', $cleanNik);
                $nikLimiterKey = 'personal_data_nik:'.$nikHash;
                $maxNikAttempts = (int) ($endpointConfig['nik_max'] ?? config('proxy.rate_limit_nik_max', 10));
                $nikDecaySeconds = (int) config('proxy.rate_limit_nik_decay', 3600);

                if (RateLimiter::tooManyAttempts($nikLimiterKey, $maxNikAttempts)) {
                    $seconds = RateLimiter::availableIn($nikLimiterKey);

                    return response()->json([
                        'success' => false,
                        'message' => 'Batas pengecekan data untuk identitas ini telah tercapai. Silakan coba kembali nanti.',
                        'retry_after' => $seconds,
                    ], 429)->header('Retry-After', (string) $seconds);
                }

                RateLimiter::hit($nikLimiterKey, $nikDecaySeconds);
            }
        }

        return $next($request);
    }
}
