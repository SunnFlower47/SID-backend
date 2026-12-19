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

class TwoFactorSetupController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactorService,
    ) {}

    public function show(Request $request): Response
    {
        $user = $request->user();
        $enabled = $user->hasTwoFactorEnabled();
        $enforced = (bool) config('auth.two_factor.enforced', false);
        $graceDeadline = $this->twoFactorService->ensureGraceDeadline($user);
        $withinGrace = $this->twoFactorService->isWithinGracePeriod($user);
        $hasPending = $this->twoFactorService->hasPendingSecret($user);

        $pendingSetup = null;
        if ($hasPending && ! $enabled) {
            $secret = (string) $user->two_factor_secret;
            $otpAuthUrl = $this->twoFactorService->buildOtpAuthUrl($user, $secret);
            $pendingSetup = [
                'manual_key' => $secret,
                'qr_data_uri' => $this->twoFactorService->renderQrDataUri($otpAuthUrl),
            ];
        }

        return Inertia::render('Auth/TwoFactorSetup', [
            'two_factor_enabled' => $enabled,
            'enforced' => $enforced,
            'grace_until' => $graceDeadline?->toIso8601String(),
            'can_skip_grace' => $enforced && ! $enabled && $withinGrace,
            'pending_setup' => $pendingSetup,
            'recovery_codes' => $request->session()->get('two_factor_recovery_codes'),
            'remaining_recovery_codes' => $this->twoFactorService->remainingRecoveryCodesCount($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup')
                ->with('error', 'Autentikasi dua faktor sudah aktif. Nonaktifkan terlebih dahulu untuk mengatur ulang.');
        }

        $secret = $this->twoFactorService->generateSecretKey();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_timestep' => null,
        ])->save();

        activity('auth')
            ->causedBy($user)
            ->withProperties(['ip' => (string) ($request->ip() ?? 'unknown')])
            ->event('two_factor_setup_started')
            ->log('two_factor_setup_started');

        return redirect()->route('two-factor.setup')
            ->with('status', 'Kunci autentikator berhasil dibuat. Pindai kode QR lalu masukkan 6 digit kode untuk konfirmasi.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup');
        }

        if (! $this->twoFactorService->hasPendingSecret($user)) {
            throw ValidationException::withMessages([
                'code' => 'Mulai penyiapan autentikasi dua faktor terlebih dahulu.',
            ]);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $ip = (string) ($request->ip() ?? 'unknown');
        $userKey = '2fa-confirm|'.$user->id.'|'.$ip;
        $ipKey = '2fa-ip|'.$ip;
        $maxAttempts = (int) config('auth.two_factor.max_attempts', 5);
        $ipMaxAttempts = (int) config('auth.two_factor.ip_max_attempts', 30);
        $decaySeconds = (int) config('auth.two_factor.decay_seconds', 60);

        if (RateLimiter::tooManyAttempts($userKey, $maxAttempts) || RateLimiter::tooManyAttempts($ipKey, $ipMaxAttempts)) {
            $seconds = max(RateLimiter::availableIn($userKey), RateLimiter::availableIn($ipKey));

            activity('auth')
                ->causedBy($user)
                ->withProperties(['ip' => $ip, 'scope' => 'setup_confirm', 'retry_after' => $seconds])
                ->event('two_factor_locked')
                ->log('two_factor_locked');

            throw ValidationException::withMessages([
                'code' => trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => (int) ceil($seconds / 60),
                ]),
            ]);
        }

        $plainCodes = $this->twoFactorService->confirmEnrollment($user, (string) $validated['code']);

        if ($plainCodes === null) {
            RateLimiter::hit($userKey, $decaySeconds);
            RateLimiter::hit($ipKey, $decaySeconds);

            activity('auth')
                ->causedBy($user)
                ->withProperties(['ip' => $ip, 'mode' => 'setup_confirm'])
                ->event('two_factor_failed')
                ->log('two_factor_failed');

            throw ValidationException::withMessages([
                'code' => 'Kode autentikasi tidak valid.',
            ]);
        }

        RateLimiter::clear($userKey);

        $authenticatedAt = $request->session()->get('auth.authenticated_at', now()->timestamp);
        $request->session()->regenerate();
        $request->session()->put([
            'auth.authenticated_at' => $authenticatedAt,
            'auth.two_factor_verified' => true,
            'auth.two_factor_verified_user_id' => $user->id,
            'auth.two_factor_verified_at' => now()->timestamp,
            'auth.two_factor_grace_skipped' => false,
        ]);

        activity('auth')
            ->causedBy($user)
            ->withProperties(['ip' => $ip])
            ->event('two_factor_enabled')
            ->log('two_factor_enabled');

        return redirect()->route('two-factor.setup')
            ->with('success', 'Autentikasi dua faktor berhasil diaktifkan. Simpan kode pemulihan di tempat yang aman.')
            ->with('two_factor_recovery_codes', $plainCodes);
    }

    public function skipGrace(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('dashboard');
        }

        if (! config('auth.two_factor.enforced', false) || ! $this->twoFactorService->isWithinGracePeriod($user)) {
            return redirect()->route('two-factor.setup')
                ->with('error', 'Masa tenggang aktivasi 2FA telah berakhir. Anda wajib mengaktifkan 2FA sebelum melanjutkan.');
        }

        $request->session()->put('auth.two_factor_grace_skipped', true);

        return redirect()->route('dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup');
        }

        $this->twoFactorService->clearTwoFactor($user);

        $request->session()->forget([
            'auth.two_factor_verified',
            'auth.two_factor_verified_user_id',
            'auth.two_factor_verified_at',
            'auth.step_up_totp_at',
            'auth.step_up_strict_at',
        ]);

        activity('auth')
            ->causedBy($user)
            ->withProperties(['ip' => (string) ($request->ip() ?? 'unknown')])
            ->event('two_factor_disabled')
            ->log('two_factor_disabled');

        if ((bool) config('auth.two_factor.enforced', false) === true) {
            return redirect()->route('two-factor.setup')
                ->with('status', 'Autentikasi dua faktor dinonaktifkan. Anda perlu mengaktifkannya kembali.');
        }

        return redirect()->route('two-factor.setup')
            ->with('success', 'Autentikasi dua faktor berhasil dinonaktifkan.');
    }
}
