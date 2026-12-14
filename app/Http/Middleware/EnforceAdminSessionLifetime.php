<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceAdminSessionLifetime
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->hasSession()) {
            return $next($request);
        }

        $absoluteMinutes = (int) config('session.absolute_lifetime', 720);
        if ($absoluteMinutes <= 0) {
            return $next($request);
        }

        $authenticatedAt = $request->session()->get('auth.authenticated_at');
        if (! is_numeric($authenticatedAt)) {
            $request->session()->put('auth.authenticated_at', now()->timestamp);

            return $next($request);
        }

        if ((now()->timestamp - (int) $authenticatedAt) >= ($absoluteMinutes * 60)) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Batas waktu sesi maksimal telah tercapai. Silakan login kembali.',
                ], 401);
            }

            return redirect()
                ->route('login')
                ->with('status', 'Batas waktu sesi maksimal telah tercapai. Silakan login kembali.');
        }

        return $next($request);
    }
}
