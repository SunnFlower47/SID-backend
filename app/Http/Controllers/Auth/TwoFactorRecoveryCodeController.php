<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TwoFactorRecoveryCodeController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactorService,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup')
                ->with('error', 'Aktifkan autentikasi dua faktor terlebih dahulu.');
        }

        $plainCodes = $this->twoFactorService->regenerateRecoveryCodes($user);

        activity('auth')
            ->causedBy($user)
            ->withProperties(['ip' => (string) ($request->ip() ?? 'unknown')])
            ->event('two_factor_recovery_regenerated')
            ->log('two_factor_recovery_regenerated');

        return redirect()->route('two-factor.setup')
            ->with('success', 'Kode pemulihan baru berhasil dibuat. Kode lama tidak berlaku lagi.')
            ->with('two_factor_recovery_codes', $plainCodes);
    }
}
