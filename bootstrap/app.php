<?php

use App\Http\Middleware\AdminSecurityMiddleware;
use App\Http\Middleware\CaptureActivityLogData;
use App\Http\Middleware\CspNonceMiddleware;
use App\Http\Middleware\EnforceAdminSessionLifetime;
use App\Http\Middleware\EnsureRecentStepUpMiddleware;
use App\Http\Middleware\EnsureTwoFactorAuthenticated;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreserveIndexFiltersMiddleware;
use App\Http\Middleware\RateLimitPersonalDataMiddleware;
use App\Http\Middleware\RecaptchaForgotPasswordMiddleware;
use App\Http\Middleware\RecaptchaResetPasswordMiddleware;
use App\Http\Middleware\ValidateProxySignatureV2;
use App\Http\Middleware\VerifyRecaptcha;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Konfigurasi eksplisit trusted proxies lewat env (default aman: localhost/loopback)
        $trustedProxies = env('TRUSTED_PROXIES', '127.0.0.1,::1');
        if ($trustedProxies === '*') {
            $middleware->trustProxies(at: '*');
        } else {
            $middleware->trustProxies(at: array_map('trim', explode(',', $trustedProxies)));
        }

        // Register custom middleware
        $middleware->alias([
            'proxy.signature.v2' => ValidateProxySignatureV2::class,
            'throttle.personal' => RateLimitPersonalDataMiddleware::class,
            'captcha' => VerifyRecaptcha::class,
            'recaptcha' => VerifyRecaptcha::class,
            'recaptcha.forgot' => RecaptchaForgotPasswordMiddleware::class,
            'recaptcha.reset' => RecaptchaResetPasswordMiddleware::class,
            'capture.activity' => CaptureActivityLogData::class,
            'csp.nonce' => CspNonceMiddleware::class,
            'admin.security' => AdminSecurityMiddleware::class,
            'two_factor.verified' => EnsureTwoFactorAuthenticated::class,
            'step.up' => EnsureRecentStepUpMiddleware::class,
        ]);

        // Add activity log capture middleware to web group
        $middleware->web(append: [
            CaptureActivityLogData::class,
            CspNonceMiddleware::class,
            AdminSecurityMiddleware::class,
            AuthenticateSession::class,
            EnforceAdminSessionLifetime::class,
            EnsureTwoFactorAuthenticated::class,
            HandleInertiaRequests::class,
            PreserveIndexFiltersMiddleware::class,
        ]);

        // API middleware group - minimal untuk private API
        $middleware->group('api', [
            // Rate limiting diatur per route, bukan di group
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if (! app()->environment(['local', 'testing']) || in_array($response->getStatusCode(), [401, 403, 404, 419, 429, 500, 503])) {
                // Jika request meminta JSON murni (API atau request non-Inertia), biarkan kembalikan default
                if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                    return $response;
                }

                // Untuk 403, 404 dll render via Inertia
                if (in_array($response->getStatusCode(), [401, 403, 404, 419, 429, 500, 503])) {
                    return Inertia::render('Errors/Error', [
                        'status' => $response->getStatusCode(),
                    ])->toResponse($request)->setStatusCode($response->getStatusCode());
                }
            }

            return $response;
        });
    })->create();
