<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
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

    private function createEnrolledUser(string $role = 'Admin Desa'): array
    {
        $password = Str::random(24);
        $secret = $this->twoFactorService->generateSecretKey();
        $recoveryCodes = $this->twoFactorService->generateRecoveryCodes();

        $user = User::factory()->create([
            'password' => Hash::make($password),
        ]);
        $user->assignRole($role);
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $this->twoFactorService->hashRecoveryCodes($recoveryCodes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_timestep' => null,
        ])->save();

        return [$user, $password, $secret, $recoveryCodes];
    }

    public function test_login_with_2fa_enabled_redirects_to_challenge_and_blocks_admin_and_auth_bypass_routes(): void
    {
        [$user, $password] = $this->createEnrolledUser();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response->assertRedirect(route('two-factor.challenge', absolute: false));
        $this->assertAuthenticatedAs($user);

        // Admin routes harus fail-closed menuju challenge
        $this->get(route('dashboard'))->assertRedirect(route('two-factor.challenge'));
        $this->get(route('contact-messages.notifications'))->assertRedirect(route('two-factor.challenge'));

        // JSON request harus mengembalikan 423 Locked
        $this->getJson(route('contact-messages.notifications'))->assertStatus(423);

        // Bypass di routes/auth.php:31-38 (confirm-password & PUT /password) wajib tertutup
        $this->get(route('password.confirm'))->assertRedirect(route('two-factor.challenge'));
        $this->post(route('password.confirm'), ['password' => $password])
            ->assertRedirect(route('two-factor.challenge'));
        $this->put(route('password.update'), [
            'current_password' => $password,
            'password' => Str::random(24),
            'password_confirmation' => Str::random(24),
        ])->assertRedirect(route('two-factor.challenge'));

        // Logout tetap diizinkan saat pra-challenge
        $this->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_successful_totp_challenge_regenerates_session_and_grants_access(): void
    {
        [$user, $password, $secret] = $this->createEnrolledUser();

        $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ])->assertRedirect(route('two-factor.challenge', absolute: false));

        $oldSessionId = session()->getId();
        $otp = $this->google2fa->getCurrentOtp($secret);

        $response = $this->post(route('two-factor.verify'), [
            'code' => $otp,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertNotSame($oldSessionId, session()->getId());
        $this->assertTrue(session('auth.two_factor_verified'));
        $this->assertSame($user->id, session('auth.two_factor_verified_user_id'));

        $this->get(route('dashboard'))->assertOk();
        $this->get(route('password.confirm'))->assertOk();

        // Replay kode OTP yang sama setelah logout & login kembali harus ditolak
        $this->post(route('logout'));
        $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $this->post(route('two-factor.verify'), ['code' => $otp])
            ->assertSessionHasErrors('code');
    }

    public function test_recovery_code_allows_single_use_challenge_and_logs_without_secret(): void
    {
        [$user, $password, , $recoveryCodes] = $this->createEnrolledUser();

        $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $usedCode = $recoveryCodes[0];
        $this->post(route('two-factor.verify'), [
            'recovery_code' => $usedCode,
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertSame(7, $this->twoFactorService->remainingRecoveryCodesCount($user->fresh()));

        $log = Activity::query()->where('log_name', 'auth')->where('event', 'two_factor_recovery_used')->latest()->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString($usedCode, json_encode($log->properties));

        // Login ulang -> recovery code yang sama harus ditolak
        $this->post(route('logout'));
        $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $this->post(route('two-factor.verify'), [
            'recovery_code' => $usedCode,
        ])->assertSessionHasErrors('code');
    }

    public function test_invalid_codes_are_throttled_locked_and_audited_without_code_value(): void
    {
        [$user] = $this->createEnrolledUser();
        config(['auth.two_factor.max_attempts' => 5, 'auth.two_factor.decay_seconds' => 60]);

        $this->actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            $badCode = sprintf('%06d', 111111 + $i);
            $this->post(route('two-factor.verify'), ['code' => $badCode])
                ->assertSessionHasErrors(['code' => 'Kode autentikasi tidak valid.']);
        }

        // Percobaan ke-6 harus terkunci sementara
        $this->post(route('two-factor.verify'), ['code' => '999999'])
            ->assertSessionHasErrors('code');

        $errorMessage = session('errors')->first('code');
        $this->assertNotSame('Kode autentikasi tidak valid.', $errorMessage);

        $failedLogs = Activity::query()->where('log_name', 'auth')->where('event', 'two_factor_failed')->get();
        $this->assertCount(5, $failedLogs);
        $this->assertStringNotContainsString('111111', $failedLogs->toJson());

        $lockLog = Activity::query()->where('log_name', 'auth')->where('event', 'two_factor_locked')->latest()->first();
        $this->assertNotNull($lockLog);
        $this->assertStringNotContainsString('999999', json_encode($lockLog->properties));
    }

    public function test_reset_password_does_not_bypass_or_clear_two_factor(): void
    {
        [$user, , $secret] = $this->createEnrolledUser();
        $newPassword = Str::random(24);
        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->post('/login', [
            'email' => $user->email,
            'password' => $newPassword,
        ])->assertRedirect(route('two-factor.challenge', absolute: false));

        $this->get(route('dashboard'))->assertRedirect(route('two-factor.challenge'));
        $this->assertSame($secret, $user->fresh()->two_factor_secret);
    }

    public function test_duplicate_api_contact_notifications_route_is_removed_and_web_route_uses_contact_permission(): void
    {
        $this->getJson('/api/v1/contact-messages/notifications')->assertNotFound();

        // Admin Desa punya contact-messages.view -> 200
        $admin = User::factory()->create(['password' => Str::random(24)]);
        $admin->assignRole('Admin Desa');
        $this->actingAs($admin)->getJson(route('contact-messages.notifications'))->assertOk();

        // Staf Desa punya surat.view tapi TIDAK punya contact-messages.view -> 403
        $staf = User::factory()->create(['password' => Str::random(24)]);
        $staf->assignRole('Staf Desa');
        session()->flush();
        $this->actingAs($staf)->getJson(route('contact-messages.notifications'))->assertForbidden();

        // Kepala Desa & Viewer punya contact-messages.view -> 200
        $kades = User::factory()->create(['password' => Str::random(24)]);
        $kades->assignRole('Kepala Desa');
        session()->flush();
        $this->actingAs($kades)->getJson(route('contact-messages.notifications'))->assertOk();
    }

    public function test_two_factor_is_compatible_with_idle_and_absolute_session_timeout(): void
    {
        [$user, $password, $secret] = $this->createEnrolledUser();
        config(['session.absolute_lifetime' => 720, 'session.lifetime' => 60]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);
        $this->post(route('two-factor.verify'), [
            'code' => $this->google2fa->getCurrentOtp($secret),
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))->assertOk();

        // Majukan waktu melewati batas absolut 720 menit -> sesi diputus total
        $this->travel(721)->minutes();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_authenticate_session_logout_revokes_other_two_factor_session(): void
    {
        [$user, $password, $secret] = $this->createEnrolledUser();
        $newPassword = Str::random(24);

        $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);
        $this->post(route('two-factor.verify'), [
            'code' => $this->google2fa->getCurrentOtp($secret),
        ])->assertRedirect(route('dashboard', absolute: false));

        // Ganti password via profil (simulasi sesi masih terautentikasi)
        $this->put(route('password.update'), [
            'current_password' => $password,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertSessionHasNoErrors();

        // Sesi saat ini tetap berjalan (tidak dikeluarkan)
        $this->get(route('dashboard'))->assertOk();

        // Simulasi perangkat lain yang masih membawa password_hash_web lama harus diputus
        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        Auth::forgetGuards();

        $this->withSession([
            'password_hash_web' => Hash::make($password),
            'auth.two_factor_verified' => true,
            'auth.two_factor_verified_user_id' => $user->id,
        ]);
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
