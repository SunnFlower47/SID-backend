<?php

namespace App\Services\Auth;

use App\Models\User;
use Carbon\Carbon;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorService
{
    private const RECOVERY_CHARSET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly Google2FA $google2fa = new Google2FA,
    ) {}

    /**
     * Generate a new Base32 TOTP secret key (160-bit / 32 chars default).
     */
    public function generateSecretKey(int $length = 32): string
    {
        return $this->google2fa->generateSecretKey($length);
    }

    /**
     * Build RFC 6238 otpauth:// URI for authenticator apps.
     */
    public function buildOtpAuthUrl(User $user, #[\SensitiveParameter] string $secret): string
    {
        $issuer = (string) config('auth.two_factor.issuer', config('app.name', 'Sistem Informasi Desa Cibatu'));

        return $this->google2fa->getQRCodeUrl($issuer, $user->email, $secret);
    }

    /**
     * Render QR code offline as SVG data-URI (compatible with CSP img-src 'self' data:).
     */
    public function renderQrDataUri(#[\SensitiveParameter] string $otpAuthUrl): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'eccLevel' => EccLevel::M,
            'outputBase64' => true,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ]);

        return (new QRCode($options))->render($otpAuthUrl);
    }

    /**
     * Verify a 6-digit TOTP code against a Base32 secret with optional anti-replay timestep.
     * Returns matched timestep integer on success, or false on failure.
     */
    public function verifyCodeAgainstSecret(
        #[\SensitiveParameter] string $secret,
        #[\SensitiveParameter] string $code,
        ?int $lastUsedTimestep = null,
        ?int $timestamp = null,
    ): int|false {
        $normalized = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $normalized)) {
            return false;
        }

        if ($secret === '') {
            return false;
        }

        $window = (int) config('auth.two_factor.window', 1);
        $counter = $timestamp !== null ? intdiv($timestamp, 30) : $this->google2fa->getTimestamp();
        $oldCounter = $lastUsedTimestep ?? 0;

        $result = $this->google2fa->verifyKeyNewer(
            $secret,
            $normalized,
            $oldCounter,
            $window,
            $counter,
        );

        return is_int($result) ? $result : false;
    }

    /**
     * Verify a TOTP code for a user with atomic conditional timestep update (prevents replay/race).
     */
    public function verifyTotpAtomically(
        User $user,
        #[\SensitiveParameter] string $code,
        ?int $timestamp = null,
    ): bool {
        $freshUser = User::query()->find($user->id);
        if (! $freshUser) {
            return false;
        }

        $plainSecret = $freshUser->two_factor_secret;
        if (! is_string($plainSecret) || $plainSecret === '') {
            return false;
        }

        $matchedTimestep = $this->verifyCodeAgainstSecret(
            $plainSecret,
            $code,
            $freshUser->two_factor_last_used_timestep,
            $timestamp,
        );

        if ($matchedTimestep === false) {
            return false;
        }

        $updated = DB::transaction(function () use ($freshUser, $matchedTimestep): int {
            return User::query()
                ->where('id', $freshUser->id)
                ->where(function ($query) use ($matchedTimestep) {
                    $query->whereNull('two_factor_last_used_timestep')
                        ->orWhere('two_factor_last_used_timestep', '<', $matchedTimestep);
                })
                ->update([
                    'two_factor_last_used_timestep' => $matchedTimestep,
                ]);
        });

        if ($updated === 1) {
            $user->two_factor_last_used_timestep = $matchedTimestep;

            return true;
        }

        return false;
    }

    /**
     * Confirm pending enrollment secret with a valid TOTP code, activate 2FA,
     * generate & store hashed recovery codes, and return plain codes ONCE.
     *
     * @return list<string>|null
     */
    public function confirmEnrollment(
        User $user,
        #[\SensitiveParameter] string $code,
        ?int $timestamp = null,
    ): ?array {
        $freshUser = User::query()->find($user->id);
        if (! $freshUser) {
            return null;
        }

        $plainSecret = $freshUser->two_factor_secret;
        if (! is_string($plainSecret) || $plainSecret === '') {
            return null;
        }

        $matchedTimestep = $this->verifyCodeAgainstSecret(
            $plainSecret,
            $code,
            null,
            $timestamp,
        );

        if ($matchedTimestep === false) {
            return null;
        }

        $plainCodes = $this->generateRecoveryCodes();
        $hashedCodes = $this->hashRecoveryCodes($plainCodes);

        DB::transaction(function () use ($freshUser, $matchedTimestep, $hashedCodes): void {
            $freshUser->forceFill([
                'two_factor_confirmed_at' => now(),
                'two_factor_last_used_timestep' => $matchedTimestep,
                'two_factor_recovery_codes' => $hashedCodes,
                'two_factor_grace_until' => null,
            ])->save();
        });

        $user->refresh();

        return $plainCodes;
    }

    /**
     * Generate unique single-use recovery codes (format XXXXX-XXXXX).
     *
     * @return list<string>
     */
    public function generateRecoveryCodes(?int $count = null): array
    {
        $total = $count ?? (int) config('auth.two_factor.recovery_code_count', 8);
        $maxIndex = strlen(self::RECOVERY_CHARSET) - 1;
        $codes = [];

        while (count($codes) < $total) {
            $raw = '';
            for ($i = 0; $i < 10; $i++) {
                $raw .= self::RECOVERY_CHARSET[random_int(0, $maxIndex)];
            }
            $formatted = substr($raw, 0, 5).'-'.substr($raw, 5, 5);
            if (! in_array($formatted, $codes, true)) {
                $codes[] = $formatted;
            }
        }

        return $codes;
    }

    /**
     * Normalize recovery code for case/hyphen/space-insensitive comparison.
     */
    public function normalizeRecoveryCode(#[\SensitiveParameter] string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', trim($code)));
    }

    /**
     * Hash an array of plaintext recovery codes into a JSON string for DB storage.
     *
     * @param  list<string>  $plainCodes
     */
    public function hashRecoveryCodes(array $plainCodes): string
    {
        $hashes = array_map(
            fn (string $code): string => Hash::make($this->normalizeRecoveryCode($code)),
            array_values($plainCodes),
        );

        return json_encode($hashes, JSON_THROW_ON_ERROR);
    }

    /**
     * Consume a single recovery code atomically inside a transaction with lockForUpdate.
     */
    public function consumeRecoveryCodeAtomically(User $user, #[\SensitiveParameter] string $code): bool
    {
        $normalized = $this->normalizeRecoveryCode($code);
        if (strlen($normalized) !== 10) {
            return false;
        }

        $consumed = DB::transaction(function () use ($user, $normalized): bool {
            /** @var User|null $locked */
            $locked = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || empty($locked->two_factor_recovery_codes)) {
                return false;
            }

            $hashes = json_decode((string) $locked->two_factor_recovery_codes, true);
            if (! is_array($hashes) || $hashes === []) {
                return false;
            }

            $matchedIndex = null;
            foreach ($hashes as $index => $hash) {
                if (is_string($hash) && Hash::check($normalized, $hash)) {
                    $matchedIndex = $index;
                    break;
                }
            }

            if ($matchedIndex === null) {
                return false;
            }

            unset($hashes[$matchedIndex]);
            $locked->forceFill([
                'two_factor_recovery_codes' => json_encode(array_values($hashes), JSON_THROW_ON_ERROR),
            ])->save();

            return true;
        });

        if ($consumed) {
            $user->refresh();
        }

        return $consumed;
    }

    /**
     * Regenerate all recovery codes for a user and return plaintext codes ONCE.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $plainCodes = $this->generateRecoveryCodes();
        $user->forceFill([
            'two_factor_recovery_codes' => $this->hashRecoveryCodes($plainCodes),
        ])->save();

        return $plainCodes;
    }

    /**
     * Return how many unused recovery codes remain for the user.
     */
    public function remainingRecoveryCodesCount(User $user): int
    {
        if (empty($user->two_factor_recovery_codes)) {
            return 0;
        }

        $hashes = json_decode((string) $user->two_factor_recovery_codes, true);

        return is_array($hashes) ? count($hashes) : 0;
    }

    /**
     * Check whether the user currently has a valid unconfirmed (pending) secret.
     */
    public function hasPendingSecret(User $user): bool
    {
        return ! empty($user->getRawOriginal('two_factor_secret'))
            && $user->two_factor_confirmed_at === null;
    }

    /**
     * Ensure grace deadline is initialized when enforcement is enabled for non-enrolled user.
     */
    public function ensureGraceDeadline(User $user): ?Carbon
    {
        if ($user->hasTwoFactorEnabled() || ! config('auth.two_factor.enforced', false)) {
            return null;
        }

        if ($user->two_factor_grace_until !== null) {
            return Carbon::instance($user->two_factor_grace_until);
        }

        $days = (int) config('auth.two_factor.grace_days', 7);
        $deadline = now()->addDays($days);

        $user->forceFill([
            'two_factor_grace_until' => $deadline,
        ])->save();

        return $deadline;
    }

    /**
     * Check whether the user is still inside their rollout grace period.
     */
    public function isWithinGracePeriod(User $user): bool
    {
        if ($user->hasTwoFactorEnabled()) {
            return false;
        }

        if (! config('auth.two_factor.enforced', false)) {
            return true;
        }

        $deadline = $this->ensureGraceDeadline($user);

        return $deadline !== null && now()->lte($deadline);
    }

    /**
     * Clear all two-factor credentials and state for a user.
     */
    public function clearTwoFactor(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_timestep' => null,
            'two_factor_grace_until' => null,
        ])->save();
    }
}
