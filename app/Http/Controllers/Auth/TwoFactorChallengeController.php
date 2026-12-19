<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorChallengeController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactorService,
    ) {}

    public function create(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user || ! $user->hasTwoFactorEnabled()) {
            return redirect()->route('dashboard');
        }

        if (
            $request->session()->get('auth.two_factor_verified') === true
            && (int) $request->session()->get('auth.two_factor_verified_user_id') === (int) $user->id
        ) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/TwoFactorChallenge', [
            'remaining_recovery_codes' => $this->twoFactorService->remainingRecoveryCodesCount($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user || ! $user->hasTwoFactorEnabled()) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $ip = (string) ($request->ip() ?? 'unknown');
        $userKey = '2fa|'.$user->id.'|'.$ip;
        $ipKey = '2fa-ip|'.$ip;
        $maxAttempts = (int) config('auth.two_factor.max_attempts', 5);
        $ipMaxAttempts = (int) config('auth.two_factor.ip_max_attempts', 30);
        $decaySeconds = (int) config('auth.two_factor.decay_seconds', 60);

        if (RateLimiter::tooManyAttempts($userKey, $maxAttempts) || RateLimiter::tooManyAttempts($ipKey, $ipMaxAttempts)) {
            $seconds = max(
                RateLimiter::availableIn($userKey),
                RateLimiter::availableIn($ipKey),
            );

            activity('auth')
                ->causedBy($user)
                ->withProperties([
                    'ip' => $ip,
                    'scope' => RateLimiter::tooManyAttempts($ipKey, $ipMaxAttempts) ? 'ip' : 'user_ip',
                    'retry_after' => $seconds,
                ])
                ->event('two_factor_locked')
                ->log('two_factor_locked');

            throw ValidationException::withMessages([
                'code' => trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => (int) ceil($seconds / 60),
                ]),
            ]);
        }

        $recoveryInput = trim((string) ($validated['recovery_code'] ?? ''));
        $codeInput = trim((string) ($validated['code'] ?? ''));

        $usedRecovery = false;
        $verified = false;

        if ($recoveryInput !== '') {
            $usedRecovery = true;
            $verified = $this->twoFactorService->consumeRecoveryCodeAtomically($user, $recoveryInput);
        } elseif ($codeInput !== '') {
            $verified = $this->twoFactorService->verifyTotpAtomically($user, $codeInput);
        }

        if (! $verified) {
            RateLimiter::hit($userKey, $decaySeconds);
            RateLimiter::hit($ipKey, $decaySeconds);

            activity('auth')
                ->causedBy($user)
                ->withProperties([
                    'ip' => $ip,
                    'mode' => $usedRecovery ? 'recovery' : 'totp',
                ])
                ->event('two_factor_failed')
                ->log('two_factor_failed');

            throw ValidationException::withMessages([
                'code' => 'Kode autentikasi tidak valid.',
            ]);
        }

        RateLimiter::clear($userKey);

        if ($usedRecovery) {
            activity('auth')
                ->causedBy($user)
                ->withProperties([
                    'ip' => $ip,
                    'remaining_recovery_codes' => $this->twoFactorService->remainingRecoveryCodesCount($user),
                ])
                ->event('two_factor_recovery_used')
                ->log('two_factor_recovery_used');
        }

        $authenticatedAt = $request->session()->get('auth.authenticated_at', now()->timestamp);
        $request->session()->regenerate();
        $request->session()->put([
            'auth.authenticated_at' => $authenticatedAt,
            'auth.two_factor_verified' => true,
            'auth.two_factor_verified_user_id' => $user->id,
            'auth.two_factor_verified_at' => now()->timestamp,
        ]);

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
