<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class TwoFactorSetupAndRolloutTest extends TestCase
{
    use RefreshDatabase;

    private Google2FA $google2fa;

    private TwoFactorService $twoFactorService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->google2fa = new Google2FA;
        $this->twoFactorService = new TwoFactorService($this->google2fa);
        config(['services.recaptcha.enabled' => false]);
        RateLimiter::clear('2fa-ip|127.0.0.1');
    }

    public function test_opt_in_enrollment_shows_qr_confirms_and_flashes_recovery_codes_once(): void
    {
        config(['auth.two_factor.enforced' => false]);
        $user = User::factory()->create(['password' => Str::random(24)]);
        $user->assignRole('Kepala Desa');

        // Opt-in: sebelum setup, dashboard tetap bisa diakses
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        // Mulai setup -> secret pending tersimpan tapi belum aktif
        $this->post(route('two-factor.enable'))->assertRedirect(route('two-factor.setup'));
        $fresh = $user->fresh();
        $this->assertFalse($fresh->hasTwoFactorEnabled());
        $this->assertTrue($this->twoFactorService->hasPendingSecret($fresh));

        // Halaman setup menampilkan QR SVG data-URI dan manual key
        $this->get(route('two-factor.setup'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/TwoFactorSetup', false)
                ->where('two_factor_enabled', false)
                ->where('pending_setup.manual_key', $fresh->two_factor_secret)
                ->where('pending_setup.qr_data_uri', fn (string $uri) => str_starts_with($uri, 'data:image/svg+xml;base64,'))
            );

        // Kode salah ditolak
        $this->post(route('two-factor.confirm'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        // Kode benar mengaktifkan 2FA dan mem-flash 8 recovery code sekali
        $otp = $this->google2fa->getCurrentOtp($fresh->two_factor_secret);
        $this->post(route('two-factor.confirm'), ['code' => $otp])
            ->assertRedirect(route('two-factor.setup'))
            ->assertSessionHas('two_factor_recovery_codes');

        $confirmed = $user->fresh();
        $this->assertTrue($confirmed->hasTwoFactorEnabled());
        $this->assertTrue(session('auth.two_factor_verified'));

        // Kunjungan pertama setelah konfirmasi menampilkan 8 recovery codes & TIDAK mengirim secret lagi
        $this->get(route('two-factor.setup'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('two_factor_enabled', true)
                ->where('pending_setup', null)
                ->has('recovery_codes', 8)
                ->where('remaining_recovery_codes', 8)
            );

        // Kunjungan kedua tidak lagi menampilkan plaintext recovery codes
        $this->get(route('two-factor.setup'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('recovery_codes', null)
                ->where('remaining_recovery_codes', 8)
            );

        $this->assertNotNull(Activity::query()->where('event', 'two_factor_setup_started')->first());
        $this->assertNotNull(Activity::query()->where('event', 'two_factor_enabled')->first());
    }

    public function test_enforced_rollout_applies_grace_period_and_blocks_after_deadline_for_all_roles(): void
    {
        config(['auth.two_factor.enforced' => true, 'auth.two_factor.grace_days' => 7]);

        foreach (['Super Admin', 'Admin Desa', 'Staf Desa', 'Kepala Desa', 'Viewer'] as $role) {
            $password = Str::random(24);
            $user = User::factory()->create(['password' => Hash::make($password)]);
            $user->assignRole($role);

            // Login diarahkan ke setup enrollment
            $this->post('/login', [
                'email' => $user->email,
                'password' => $password,
            ])->assertRedirect(route('two-factor.setup'));

            // Dalam masa tenggang boleh skip sementara
            $this->get(route('dashboard'))->assertRedirect(route('two-factor.setup'));
            $this->post(route('two-factor.skip-grace'))->assertRedirect(route('dashboard'));
            $this->get(route('dashboard'))->assertOk();

            // Setelah grace deadline lewat, tidak boleh skip dan dipaksa setup
            $user->forceFill(['two_factor_grace_until' => now()->subMinute()])->save();
            $this->actingAs($user->fresh());
            session()->forget('auth.two_factor_grace_skipped');
            $this->get(route('dashboard'))->assertRedirect(route('two-factor.setup'));
            $this->post(route('two-factor.skip-grace'))->assertRedirect(route('two-factor.setup'));

            $this->post(route('logout'));
        }
    }

    public function test_regenerate_recovery_codes_invalidates_old_codes_and_disable_clears_state(): void
    {
        config(['auth.two_factor.enforced' => false]);
        $user = User::factory()->create(['password' => Str::random(24)]);
        $secret = $this->twoFactorService->generateSecretKey();
        $oldCodes = $this->twoFactorService->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $this->twoFactorService->hashRecoveryCodes($oldCodes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($user)
            ->withSession([
                'auth.two_factor_verified' => true,
                'auth.two_factor_verified_user_id' => $user->id,
                'auth.step_up_user_id' => $user->id,
                'auth.step_up_totp_at' => now()->timestamp,
            ]);

        $this->post(route('two-factor.recovery-codes.regenerate'))
            ->assertRedirect(route('two-factor.setup'))
            ->assertSessionHas('two_factor_recovery_codes');

        $newCodes = session('two_factor_recovery_codes');
        $this->assertCount(8, $newCodes);
        $this->assertFalse($this->twoFactorService->consumeRecoveryCodeAtomically($user->fresh(), $oldCodes[0]));
        $this->assertTrue($this->twoFactorService->consumeRecoveryCodeAtomically($user->fresh(), $newCodes[0]));

        $this->delete(route('two-factor.disable'))
            ->assertRedirect(route('two-factor.setup'));

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNotNull(Activity::query()->where('event', 'two_factor_recovery_regenerated')->first());
        $this->assertNotNull(Activity::query()->where('event', 'two_factor_disabled')->first());
    }
}
