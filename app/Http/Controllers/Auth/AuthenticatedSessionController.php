<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(Request $request): Response
    {
        // Fallback defensive: pastikan csp_nonce selalu tersedia walau middleware tidak terpasang
        $nonce = $request->attributes->get('csp_nonce') ?? base64_encode(random_bytes(16));

        return Inertia::render('Auth/Login', [
            'csp_nonce' => $nonce,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        // reCAPTCHA diverifikasi di middleware `recaptcha` (routes/auth.php)
        // Hindari verifikasi ganda di controller karena token v3 one-time use
        // dan bisa memicu error `timeout-or-duplicate` pada validasi kedua.

        $request->authenticate();

        $request->session()->regenerate();
        $request->session()->forget([
            'auth.two_factor_verified',
            'auth.two_factor_verified_user_id',
            'auth.two_factor_verified_at',
            'auth.two_factor_grace_skipped',
            'auth.step_up_totp_at',
            'auth.step_up_strict_at',
        ]);
        $request->session()->put('auth.authenticated_at', now()->timestamp);

        $user = $request->user();
        if ($user && $user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.challenge');
        }

        if ($user && (bool) config('auth.two_factor.enforced', false) === true && Route::has('two-factor.setup')) {
            return redirect()->route('two-factor.setup');
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        try {
            Log::info('Logout attempt', [
                'user_id' => Auth::id(),
                'user_name' => Auth::user() ? Auth::user()->name : 'No user',
                'user_role' => Auth::user() ? Auth::user()->roles->pluck('name')->toArray() : 'No roles',
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            // Force logout regardless of user state
            if (Auth::check()) {
                Auth::guard('web')->logout();
            }

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            Log::info('Logout successful');
            session()->flash('success', 'Anda telah berhasil logout');

            return redirect('/');

        } catch (\Exception $e) {
            Log::error('Logout error: '.$e->getMessage());

            // Force logout even if there's an error
            if (Auth::check()) {
                Auth::guard('web')->logout();
            }
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/');
        }
    }
}
