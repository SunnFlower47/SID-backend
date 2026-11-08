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
     * Throttle ketat per-IP (5/menit) dan per-NIK (10/jam) untuk endpoint data personal.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $clientIp = $request->attributes->get('proxy_client_ip') ?? $request->ip();

        // 1. Rate Limiting per IP: 5 request per menit
        $ipLimiterKey = 'personal_data_ip:'.md5($clientIp);
        $maxIpAttempts = (int) config('proxy.rate_limit_ip_max', 5);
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

        // 2. Rate Limiting per NIK: 10 request per jam (kunci cache menggunakan SHA-256 hash dari NIK)
        $nik = $request->input('nik');
        if ($nik && is_string($nik)) {
            $cleanNik = trim($nik);
            if (strlen($cleanNik) === 16 && ctype_digit($cleanNik)) {
                $nikHash = hash('sha256', $cleanNik);
                $nikLimiterKey = 'personal_data_nik:'.$nikHash;
                $maxNikAttempts = (int) config('proxy.rate_limit_nik_max', 10);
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
