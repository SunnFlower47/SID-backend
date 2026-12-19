<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRecentStepUpMiddleware
{
    public function handle(Request $request, Closure $next, string $tier = 'totp'): Response
    {
        $normalizedTier = $tier === 'strict' ? 'strict' : 'totp';

        if (self::hasRecentStepUp($request, $normalizedTier)) {
            return $next($request);
        }

        return self::challengeResponse($request, $normalizedTier);
    }

    /**
     * Check whether the current session holds a valid step-up confirmation for the required tier.
     */
    public static function hasRecentStepUp(Request $request, string $tier = 'totp'): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        if ((int) $request->session()->get('auth.step_up_user_id') !== (int) $user->id) {
            return false;
        }

        $timeout = (int) config('auth.two_factor.step_up_timeout', 300);
        $now = now()->timestamp;

        $strictAt = $request->session()->get('auth.step_up_strict_at');
        if (is_numeric($strictAt) && ($now - (int) $strictAt) < $timeout) {
            return true;
        }

        if ($tier === 'strict') {
            return false;
        }

        $totpAt = $request->session()->get('auth.step_up_totp_at');

        return is_numeric($totpAt) && ($now - (int) $totpAt) < $timeout;
    }

    /**
     * Dynamically enforce strict step-up inside a controller (returns null if satisfied).
     */
    public static function requireStrict(Request $request): Response|RedirectResponse|null
    {
        if (self::hasRecentStepUp($request, 'strict')) {
            return null;
        }

        return self::challengeResponse($request, 'strict');
    }

    private static function challengeResponse(Request $request, string $tier): Response
    {
        $request->session()->put('auth.step_up_required_tier', $tier);

        if ($request->isMethod('GET')) {
            redirect()->setIntendedUrl($request->fullUrl());
        } else {
            redirect()->setIntendedUrl(url()->previous(route('dashboard')));
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => 'Konfirmasi ulang keamanan diperlukan sebelum melakukan tindakan ini.',
                'step_up_tier' => $tier,
            ], 423);
        }

        return redirect()->route('step-up.show', ['tier' => $tier]);
    }
}
