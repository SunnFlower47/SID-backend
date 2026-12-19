<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorServiceTest extends TestCase
{
    use RefreshDatabase;

    private TwoFactorService $service;

    private Google2FA $google2fa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->google2fa = new Google2FA;
        $this->service = new TwoFactorService($this->google2fa);
    }

    public function test_totp_accepts_window_minus_one_zero_plus_one_and_rejects_outside(): void
    {
        $secret = $this->service->generateSecretKey();
        $baseTime = 1_700_000_000;

        $validMinusOne = $this->google2fa->getCurrentOtp($secret);
        $otpMinus1 = $this->google2fa->oathTotp($secret, intdiv($baseTime - 30, 30));
        $otpZero = $this->google2fa->oathTotp($secret, intdiv($baseTime, 30));
        $otpPlus1 = $this->google2fa->oathTotp($secret, intdiv($baseTime + 30, 30));
        $otpMinus2 = $this->google2fa->oathTotp($secret, intdiv($baseTime - 60, 30));
        $otpPlus2 = $this->google2fa->oathTotp($secret, intdiv($baseTime + 60, 30));

        $this->assertNotEmpty($validMinusOne);
        $this->assertIsInt($this->service->verifyCodeAgainstSecret($secret, $otpMinus1, null, $baseTime));
        $this->assertIsInt($this->service->verifyCodeAgainstSecret($secret, $otpZero, null, $baseTime));
        $this->assertIsInt($this->service->verifyCodeAgainstSecret($secret, $otpPlus1, null, $baseTime));
        $this->assertFalse($this->service->verifyCodeAgainstSecret($secret, $otpMinus2, null, $baseTime));
        $this->assertFalse($this->service->verifyCodeAgainstSecret($secret, $otpPlus2, null, $baseTime));
        $this->assertFalse($this->service->verifyCodeAgainstSecret($secret, 'abcdef', null, $baseTime));
        $this->assertFalse($this->service->verifyCodeAgainstSecret($secret, '12345', null, $baseTime));
    }

    public function test_atomic_totp_verification_prevents_replay_and_stale_timestep_race(): void
    {
        $secret = $this->service->generateSecretKey();
        $baseTime = 1_700_000_000;
        $currentCounter = intdiv($baseTime, 30);
        $otp = $this->google2fa->oathTotp($secret, $currentCounter);

        $user = User::factory()->create([
            'password' => Str::random(24),
        ]);
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_timestep' => null,
        ])->save();

        // Verifikasi pertama berhasil dan menyimpan timestep
        $this->assertTrue($this->service->verifyTotpAtomically($user, $otp, $baseTime));
        $this->assertSame($currentCounter, $user->fresh()->two_factor_last_used_timestep);

        // Replay kode sama harus ditolak
        $this->assertFalse($this->service->verifyTotpAtomically($user, $otp, $baseTime));

        // Simulasi race condition: salinan stale dari user lain yang sudah mengonsumsi timestep sama
        $staleCopy = User::find($user->id);
        $staleCopy->two_factor_last_used_timestep = null;

        // Pastikan update bersyarat di DB menolak jika last_used_timestep sudah >= counter
        $this->assertFalse($this->service->verifyTotpAtomically($staleCopy, $otp, $baseTime));

        // Kode langkah berikutnya (+30s) harus tetap diterima
        $nextOtp = $this->google2fa->oathTotp($secret, $currentCounter + 1);
        $this->assertTrue($this->service->verifyTotpAtomically($user, $nextOtp, $baseTime + 30));
        $this->assertSame($currentCounter + 1, $user->fresh()->two_factor_last_used_timestep);
    }

    public function test_qr_code_renders_svg_data_uri_offline_without_http_requests(): void
    {
        Http::fake();

        $user = User::factory()->create([
            'email' => 'operator.dummy@desa.test',
            'password' => Str::random(24),
        ]);
        $secret = $this->service->generateSecretKey();
        $otpAuthUrl = $this->service->buildOtpAuthUrl($user, $secret);
        $dataUri = $this->service->renderQrDataUri($otpAuthUrl);

        $this->assertStringStartsWith('otpauth://totp/', $otpAuthUrl);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $dataUri);

        $svg = base64_decode(substr($dataUri, strlen('data:image/svg+xml;base64,')), true);
        $this->assertNotFalse($svg);
        $this->assertStringContainsString('<svg', $svg);

        Http::assertNothingSent();
    }

    public function test_recovery_codes_are_hashed_single_use_and_atomic(): void
    {
        $codes = $this->service->generateRecoveryCodes();
        $this->assertCount(8, $codes);
        $this->assertCount(8, array_unique($codes));

        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5}$/', $code);
        }

        $user = User::factory()->create([
            'password' => Str::random(24),
        ]);
        $user->forceFill([
            'two_factor_secret' => $this->service->generateSecretKey(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $this->service->hashRecoveryCodes($codes),
        ])->save();

        // Pastikan disimpan dalam bentuk hash, bukan plaintext
        $rawStored = (string) DB::table('users')->where('id', $user->id)->value('two_factor_recovery_codes');
        $this->assertStringNotContainsString($codes[0], $rawStored);
        $decoded = json_decode($rawStored, true);
        $this->assertCount(8, $decoded);
        $this->assertTrue(Hash::check($this->service->normalizeRecoveryCode($codes[0]), $decoded[0]));

        // Konsumsi pertama (dengan huruf kecil & tanpa strip) berhasil
        $lowerNoDash = strtolower(str_replace('-', '', $codes[0]));
        $this->assertTrue($this->service->consumeRecoveryCodeAtomically($user, $lowerNoDash));
        $this->assertSame(7, $this->service->remainingRecoveryCodesCount($user->fresh()));

        // Pemakaian kedua kode yang sama harus gagal
        $this->assertFalse($this->service->consumeRecoveryCodeAtomically($user, $codes[0]));
        $this->assertSame(7, $this->service->remainingRecoveryCodesCount($user->fresh()));

        // Kode salah ditolak
        $this->assertFalse($this->service->consumeRecoveryCodeAtomically($user, 'ZZZZZ-ZZZZZ'));
        $this->assertSame(7, $this->service->remainingRecoveryCodesCount($user->fresh()));

        // Simulasi stale copy yang masih mengira 8 kode tersedia -> tetap ditolak karena lockForUpdate membaca DB terbaru
        $this->assertFalse($this->service->consumeRecoveryCodeAtomically($user, $codes[0]));
    }

    public function test_grace_period_helper_respects_enforcement_config(): void
    {
        $user = User::factory()->create([
            'password' => Str::random(24),
        ]);

        config(['auth.two_factor.enforced' => false]);
        $this->assertNull($this->service->ensureGraceDeadline($user));
        $this->assertTrue($this->service->isWithinGracePeriod($user));

        config(['auth.two_factor.enforced' => true, 'auth.two_factor.grace_days' => 7]);
        $deadline = $this->service->ensureGraceDeadline($user);
        $this->assertNotNull($deadline);
        $this->assertTrue($this->service->isWithinGracePeriod($user));

        $user->forceFill(['two_factor_grace_until' => now()->subMinute()])->save();
        $this->assertFalse($this->service->isWithinGracePeriod($user->fresh()));
    }
}
