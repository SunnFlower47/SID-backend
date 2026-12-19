<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactorService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorAuthenticated
{
    /**
     * Route names exempt from 2FA challenge/enrollment redirection.
     *
     * @var list<string>
     */
    private const ALLOWED_ROUTE_NAMES = [
        'two-factor.challenge',
        'two-factor.verify',
        'two-factor.setup',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.skip-grace',
        'logout',
        'clear-session-message',
        'welcome',
        'privacy-policy',
        'terms-of-service',
        'verifikasi.surat',
        'peraturan-desa.download',
    ];

    public function __construct(
        private readonly TwoFactorService $twoFactorService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();
        if ($routeName !== null && in_array($routeName, self::ALLOWED_ROUTE_NAMES, true)) {
            return $next($request);
        }

        if ($user->hasTwoFactorEnabled()) {
            $verified = $request->session()->get('auth.two_factor_verified') === true
                && (int) $request->session()->get('auth.two_factor_verified_user_id') === (int) $user->id;

            if (! $verified) {
                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json([
                        'message' => 'Verifikasi autentikasi dua faktor diperlukan.',
                    ], 423);
                }

                return redirect()->route('two-factor.challenge');
            }

            return $next($request);
        }

        if ((bool) config('auth.two_factor.enforced', false) === true) {
            $this->twoFactorService->ensureGraceDeadline($user);
            $withinGrace = $this->twoFactorService->isWithinGracePeriod($user);

            if ($withinGrace && $request->session()->get('auth.two_factor_grace_skipped') === true) {
                return $next($request);
            }

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json([
                    'message' => 'Aktivasi autentikasi dua faktor wajib diselesaikan.',
                ], 423);
            }

            if (Route::has('two-factor.setup')) {
                return redirect()->route('two-factor.setup');
            }

            abort(423, 'Aktivasi autentikasi dua faktor wajib diselesaikan.');
        }

        return $next($request);
    }
}
