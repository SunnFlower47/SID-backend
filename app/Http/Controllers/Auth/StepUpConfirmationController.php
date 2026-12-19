<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StepUpConfirmationController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactorService,
    ) {}

    public function show(Request $request): Response
    {
        $tier = $request->query('tier', $request->session()->get('auth.step_up_required_tier', 'totp'));
        $normalizedTier = $tier === 'strict' ? 'strict' : 'totp';
        $user = $request->user();

        return Inertia::render('Auth/ConfirmStepUp', [
            'tier' => $normalizedTier,
            'two_factor_enabled' => $user ? $user->hasTwoFactorEnabled() : false,
            'timeout_seconds' => (int) config('auth.two_factor.step_up_timeout', 300),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'tier' => ['required', 'in:totp,strict'],
            'password' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:20'],
        ]);

        $tier = (string) $validated['tier'];
        $hasTwoFactor = $user->hasTwoFactorEnabled();

        $ip = (string) ($request->ip() ?? 'unknown');
        $userKey = 'step-up|'.$user->id.'|'.$ip;
        $ipKey = '2fa-ip|'.$ip;
        $maxAttempts = (int) config('auth.two_factor.max_attempts', 5);
        $ipMaxAttempts = (int) config('auth.two_factor.ip_max_attempts', 30);
        $decaySeconds = (int) config('auth.two_factor.decay_seconds', 60);

        if (RateLimiter::tooManyAttempts($userKey, $maxAttempts) || RateLimiter::tooManyAttempts($ipKey, $ipMaxAttempts)) {
            $seconds = max(RateLimiter::availableIn($userKey), RateLimiter::availableIn($ipKey));

            activity('auth')
                ->causedBy($user)
                ->withProperties(['ip' => $ip, 'scope' => "step_up_{$tier}", 'retry_after' => $seconds])
                ->event('two_factor_locked')
                ->log('two_factor_locked');

            throw ValidationException::withMessages([
                'code' => trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => (int) ceil($seconds / 60),
                ]),
            ]);
        }

        $passwordInput = (string) ($validated['password'] ?? '');
        $codeInput = trim((string) ($validated['code'] ?? ''));

        $verified = false;
        if ($hasTwoFactor) {
            if ($tier === 'strict') {
                $passwordOk = $passwordInput !== '' && Hash::check($passwordInput, $user->password);
                $codeOk = $passwordOk && $codeInput !== '' && $this->twoFactorService->verifyTotpAtomically($user, $codeInput);
                $verified = $passwordOk && $codeOk;
            } else {
                $verified = $codeInput !== '' && $this->twoFactorService->verifyTotpAtomically($user, $codeInput);
            }
        } else {
            // Masa opt-in / grace period sebelum 2FA aktif: wajib konfirmasi password saat ini
            $verified = $passwordInput !== '' && Hash::check($passwordInput, $user->password);
        }

        if (! $verified) {
            RateLimiter::hit($userKey, $decaySeconds);
            RateLimiter::hit($ipKey, $decaySeconds);

            activity('auth')
                ->causedBy($user)
                ->withProperties(['ip' => $ip, 'mode' => "step_up_{$tier}"])
                ->event('two_factor_failed')
                ->log('two_factor_failed');

            throw ValidationException::withMessages([
                'code' => 'Verifikasi keamanan gagal. Periksa kembali kredensial Anda.',
            ]);
        }

        RateLimiter::clear($userKey);

        $timestamp = now()->timestamp;
        $sessionData = [
            'auth.step_up_user_id' => $user->id,
            'auth.step_up_totp_at' => $timestamp,
        ];
        if ($tier === 'strict') {
            $sessionData['auth.step_up_strict_at'] = $timestamp;
        }
        $request->session()->put($sessionData);
        $request->session()->forget('auth.step_up_required_tier');

        activity('auth')
            ->causedBy($user)
            ->withProperties(['ip' => $ip, 'tier' => $tier])
            ->event('two_factor_step_up_confirmed')
            ->log('two_factor_step_up_confirmed');

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
