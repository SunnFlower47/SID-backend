<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Test karakterisasi perilaku autentikasi baseline (Fase 1).
 * Membuktikan kondisi kontrol saat ini tanpa mengubah perilaku aplikasi.
 */
class AuthBaselineCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_regenerates_session_and_logout_invalidates_and_rotates_token(): void
    {
        $user = User::factory()->create();

        $this->get('/login')->assertOk();
        $sessionIdBefore = session()->getId();

        $loginResponse = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $loginResponse->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionIdBefore, session()->getId());

        $sessionIdAfterLogin = session()->getId();
        $csrfBeforeLogout = session()->token();

        $logoutResponse = $this->post('/logout');
        $logoutResponse->assertRedirect('/');
        $this->assertGuest();
        $this->assertNotSame($sessionIdAfterLogin, session()->getId());
        $this->assertNotSame($csrfBeforeLogout, session()->token());

        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_login_throttle_is_scoped_to_email_plus_ip_only_allowing_password_spraying(): void
    {
        $userA = User::factory()->create(['email' => 'alpha@example.test']);
        $userB = User::factory()->create(['email' => 'beta@example.test']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => $userA->email,
                'password' => 'wrong-pass-123',
            ])->assertSessionHasErrors('email');
        }

        // Percobaan ke-6 untuk email+IP yang sama memicu pesan auth.throttle
        $locked = $this->post('/login', [
            'email' => $userA->email,
            'password' => 'wrong-pass-123',
        ]);
        $locked->assertSessionHasErrors('email');
        $this->assertStringContainsString('too many login attempts', strtolower((string) session('errors')->first('email')));

        // Email berbeda dari IP yang sama belum dibatasi karena tidak ada limit per-IP global
        $otherEmail = $this->post('/login', [
            'email' => $userB->email,
            'password' => 'wrong-pass-123',
        ]);
        $otherEmail->assertSessionHasErrors('email');
        $this->assertSame(__('auth.failed'), session('errors')->first('email'));

        RateLimiter::clear(strtolower($userA->email).'|127.0.0.1');
        RateLimiter::clear(strtolower($userB->email).'|127.0.0.1');
    }

    public function test_login_remember_me_is_currently_enabled_and_sets_remember_cookie(): void
    {
        $user = User::factory()->create(['remember_token' => null]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'remember' => true,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_session_cookie_defaults_and_absence_of_idle_timeout_middleware(): void
    {
        $this->assertSame(30, config('session.lifetime'));
        $this->assertTrue((bool) config('session.encrypt'));
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertTrue((bool) config('session.secure'));
        $this->assertSame('strict', config('session.same_site'));
        $this->assertFalse(in_array('Illuminate\Session\Middleware\AuthenticateSession', app(Kernel::class)->getMiddlewareGroups()['web'] ?? [], true));
    }

    public function test_weak_8_char_passwords_are_currently_accepted_across_all_active_paths(): void
    {
        Permission::firstOrCreate(['name' => 'users.create', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $role->givePermissionTo('users.create');

        $admin = User::factory()->create();
        $admin->assignRole($role);

        // 1. SettingsController::createUser menerima 8 karakter lemah ("12345678")
        $this->actingAs($admin)->post(route('settings.users.create'), [
            'name' => 'Operator Uji',
            'email' => 'operator.uji@example.test',
            'password' => '12345678',
            'password_confirmation' => '12345678',
            'role' => $role->id,
        ])->assertSessionHasNoErrors();

        $created = User::where('email', 'operator.uji@example.test')->first();
        $this->assertNotNull($created);

        // 2. ProfileController::updatePassword menerima 8 karakter lemah ("abcdefgh")
        $this->actingAs($created)->patch(route('profile.password.update'), [
            'current_password' => '12345678',
            'password' => 'abcdefgh',
            'password_confirmation' => 'abcdefgh',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('abcdefgh', $created->fresh()->password));
    }

    public function test_password_reset_leaks_user_existence(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'warga.admin@example.test']);

        // Email tidak terdaftar memicu error spesifik INVALID_USER
        $unknown = $this->post('/forgot-password', ['email' => 'tidakada@example.test']);
        $unknown->assertSessionHasErrors('email');
        $this->assertSame(__('passwords.user'), session('errors')->first('email'));

        // Email terdaftar memicu status sukses RESET_LINK_SENT
        $known = $this->post('/forgot-password', ['email' => $user->email]);
        $known->assertSessionHasNoErrors()->assertSessionHas('status', __('passwords.sent'));

        // Reset password dengan email tidak terdaftar juga membocorkan pesan "Email tidak ditemukan."
        $resetUnknown = $this->post('/reset-password', [
            'token' => 'fake-token-123',
            'email' => 'tidakada@example.test',
            'password' => 'newpass12',
            'password_confirmation' => 'newpass12',
        ]);
        $resetUnknown->assertSessionHasErrors('email');
        $this->assertSame('Email tidak ditemukan.', session('errors')->first('email'));
    }

    public function test_password_update_does_not_invalidate_other_sessions(): void
    {
        $user = User::factory()->create(['email' => 'warga.admin2@example.test']);

        // Sesi database lain milik pengguna tetap bertahan (tidak dihapus & AuthenticateSession tidak aktif)
        Config::set('session.driver', 'database');
        DB::table('sessions')->insert([
            'id' => 'other-device-session-id',
            'user_id' => $user->id,
            'ip_address' => '10.10.10.2',
            'user_agent' => 'OtherBrowser',
            'payload' => base64_encode('dummy'),
            'last_activity' => time(),
        ]);

        $this->actingAs($user);
        $this->patch(route('profile.password.update'), [
            'current_password' => 'password',
            'password' => 'newpass12',
            'password_confirmation' => 'newpass12',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('sessions', [
            'id' => 'other-device-session-id',
            'user_id' => $user->id,
        ]);
        $this->get('/dashboard')->assertOk();
    }

    public function test_seeder_runs_in_production_and_creates_default_users_with_literal_password(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        Config::set('app.env', 'production');

        ob_start();
        try {
            $this->artisan('db:seed', [
                '--class' => RolesAndPermissionsSeeder::class,
                '--force' => true,
            ])->assertExitCode(0);
        } finally {
            ob_end_clean();
        }

        $superAdmin = User::where('email', 'superadmin@desacibatu.com')->first();
        $this->assertNotNull($superAdmin);
        $this->assertTrue(Hash::check('password', $superAdmin->password));
    }

    public function test_public_api_csrf_token_endpoint_is_accessible_without_auth_or_proxy_signature(): void
    {
        $response = $this->getJson('/api/v1/csrf-token');

        $response->assertOk()
            ->assertJsonStructure(['csrf_token', 'expires_at']);
    }
}
