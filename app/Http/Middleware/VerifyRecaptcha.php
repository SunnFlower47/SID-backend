<?php

namespace App\Http\Middleware;

use App\Helpers\RecaptchaHelper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyRecaptcha
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     * @param  string|null  $version  (v2 atau v3)
     */
    public function handle(Request $request, Closure $next, $version = null): Response
    {
        if (! config('services.recaptcha.enabled')) {
            return $next($request);
        }

        // 1. Ekstraksi reCAPTCHA v2 (Checkbox) - Header X-Recaptcha-Token atau input g-recaptcha-response
        $v2Token = $request->header('X-Recaptcha-Token') ?? $request->input('g-recaptcha-response');

        // 2. Ekstraksi reCAPTCHA v3 (Invisible) - Header X-Recaptcha-V3-Token atau input recaptcha_v3_token
        $v3Token = $request->header('X-Recaptcha-V3-Token') ?? $request->input('recaptcha_v3_token');

        // 3. Fallback jika dikirim via input generic 'recaptcha_token' di body
        if ($request->filled('recaptcha_token')) {
            $genericToken = $request->input('recaptcha_token');
            if ($version === 'v2') {
                $v2Token = $v2Token ?? $genericToken;
            } elseif ($version === 'v3') {
                $v3Token = $v3Token ?? $genericToken;
            } else {
                // Rute generic tanpa parameter versi (misal: /search-penduduk, /surat-status, /login):
                // Jika tidak ada token v2 maupun v3 dari header/input spesifik, tetapkan sebagai v3Token
                if (! $v2Token && ! $v3Token) {
                    $v3Token = $genericToken;
                }
            }
        }

        // Jika rute mewajibkan V2 secara spesifik
        if ($version === 'v2') {
            if (! $v2Token || ! RecaptchaHelper::verifyV2($v2Token)) {
                if ($request->is('api/*') || $request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Verifikasi reCAPTCHA v2 gagal atau token kadaluwarsa.',
                        'error' => 'RECAPTCHA_V2_FAILED',
                    ], 403);
                }
                if ($request->header('X-Inertia')) {
                    return back()->withInput()->withErrors([
                        'g-recaptcha-response' => 'Verifikasi reCAPTCHA v2 gagal atau token kadaluwarsa.',
                        'recaptcha_token' => 'Verifikasi reCAPTCHA v2 gagal atau token kadaluwarsa.',
                    ]);
                }

                return back()->withInput()->with('error', 'Verifikasi reCAPTCHA v2 gagal.');
            }

            return $next($request);
        }

        // Jika rute mewajibkan V3 secara spesifik
        if ($version === 'v3') {
            if (! $v3Token || ! RecaptchaHelper::verifyV3($v3Token)) {
                if ($request->is('api/*') || $request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Verifikasi keamanan (v3) gagal.',
                        'error' => 'RECAPTCHA_V3_FAILED',
                    ], 403);
                }
                if ($request->header('X-Inertia')) {
                    return back()->withInput()->withErrors([
                        'recaptcha_token' => 'Verifikasi keamanan (v3) gagal.',
                        'g-recaptcha-response' => 'Verifikasi keamanan (v3) gagal.',
                    ]);
                }

                return back()->withInput()->with('error', 'Verifikasi keamanan (v3) gagal.');
            }

            return $next($request);
        }

        // Default: Cek salah satu (V2 diprioritaskan untuk Form Submit)
        $errorMsg = null;
        $errorCode = null;

        if ($v2Token) {
            if (! RecaptchaHelper::verifyV2($v2Token)) {
                $errorMsg = 'Verifikasi reCAPTCHA gagal.';
                $errorCode = 'RECAPTCHA_FAILED';
            }
        } elseif ($v3Token) {
            if (! RecaptchaHelper::verifyV3($v3Token)) {
                $errorMsg = 'Verifikasi keamanan gagal.';
                $errorCode = 'RECAPTCHA_FAILED';
            }
        } else {
            // Jika tidak ada token sama sekali
            $errorMsg = 'Keamanan tambahan (reCAPTCHA) diperlukan.';
            $errorCode = 'RECAPTCHA_REQUIRED';
        }

        if ($errorMsg) {
            // Jika request adalah API atau meminta JSON
            if ($request->is('api/*') || $request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMsg,
                    'error' => $errorCode,
                ], 403);
            }

            // Jika request adalah Inertia
            if ($request->header('X-Inertia')) {
                return back()->withInput()->withErrors([
                    'recaptcha_token' => $errorMsg,
                    'g-recaptcha-response' => $errorMsg,
                ]);
            }

            // Jika rute Web biasa (Blade)
            return back()->withInput()->with('error', $errorMsg);
        }

        return $next($request);
    }
}
