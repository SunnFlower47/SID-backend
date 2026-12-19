<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\CustomPasswordResetNotification;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SessionRevocationAndResetTest extends TestCase
{
    use RefreshDatabase;

    private function resetClientContext(): void
    {
        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        Auth::forgetGuards();
    }

    private function loginFreshSession(User $user, string $credential): string
    {
        $this->resetClientContext();

        $this->withCookies([])->post('https://localhost/login', [
            'email' => $user->email,
            'password' => $credential,
        ])->assertRedirect(route('dashboard', absolute: false));

        return session()->getId();
    }

    private function getWithSessionCookie(string $uri, string $sessionId): TestResponse
    {
        $this->resetClientContext();

        return $this->withCookie(config('session.cookie'), $sessionId)->get($uri);
    }

    private function patchWithSessionCookie(string $uri, string $sessionId, array $data): TestResponse
    {
        $this->resetClientContext();

        return $this->withCookie(config('session.cookie'), $sessionId)
            ->from('https://localhost/profile')
            ->patch($uri, $data);
    }

    private function putWithSessionCookie(string $uri, string $sessionId, array $data): TestResponse
    {
        $this->resetClientContext();

        return $this->withCookie(config('session.cookie'), $sessionId)
            ->from('https://localhost/profile')
            ->put($uri, $data);
    }

    public function test_authenticate_session_middleware_is_enabled_in_web_group(): void
    {
        $webMiddlewares = app(Kernel::class)->getMiddlewareGroups()['web'] ?? [];

        $this->assertContains(AuthenticateSession::class, $webMiddlewares);
    }

    public function test_changing_own_password_keeps_current_session_alive_and_terminates_other_sessions_in_database_driver(): void
    {
        Config::set('session.driver', 'database');

        $initialPass = Str::random(16);
        $newPass = Str::random(16);
        $user = User::factory()->create([
            'password' => Hash::make($initialPass),
            'remember_token' => Str::random(24),
        ]);
        $oldRemember = $user->remember_token;

        // Sesi A (perangkat lain) dan Sesi B (perangkat aktif saat ini)
        $sessionA = $this->loginFreshSession($user, $initialPass);
        $sessionB = $this->loginFreshSession($user, $initialPass);
        $this->assertNotSame($sessionA, $sessionB);

        $this->assertDatabaseHas('sessions', ['id' => $sessionA, 'user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => $sessionB, 'user_id' => $user->id]);

        // Ganti password sendiri lewat ProfileController::updatePassword dari Sesi B
        $this->patchWithSessionCookie('https://localhost/profile/password', $sessionB, [
            'current_password' => $initialPass,
            'password' => $newPass,
            'password_confirmation' => $newPass,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check($newPass, $user->fresh()->password));
        $this->assertNotSame($oldRemember, $user->fresh()->remember_token);

        // Baris sessions Sesi A terhapus, Sesi B tetap ada dan masih dapat mengakses dashboard
        $this->assertDatabaseMissing('sessions', ['id' => $sessionA]);
        $this->assertDatabaseHas('sessions', ['id' => $sessionB, 'user_id' => $user->id]);
        $this->getWithSessionCookie('https://localhost/dashboard', $sessionB)->assertOk();
        $this->getWithSessionCookie('https://localhost/dashboard', $sessionA)->assertRedirect('/login');
    }

    public function test_changing_own_password_via_password_route_rejects_other_session_via_authenticate_session_on_file_driver(): void
    {
        Config::set('session.driver', 'file');

        $initialPass = Str::random(16);
        $newPass = Str::random(16);
        $user = User::factory()->create(['password' => Hash::make($initialPass)]);

        $sessionA = $this->loginFreshSession($user, $initialPass);
        $sessionB = $this->loginFreshSession($user, $initialPass);

        // Hapus session via PasswordController::update (PUT /password) dari Sesi B
        $this->putWithSessionCookie('https://localhost/password', $sessionB, [
            'current_password' => $initialPass,
            'password' => $newPass,
            'password_confirmation' => $newPass,
        ])->assertSessionHasNoErrors();

        // Sesi B tetap terautentikasi, Sesi A ditolak oleh AuthenticateSession karena hash berubah
        $this->getWithSessionCookie('https://localhost/dashboard', $sessionB)->assertOk();
        $this->getWithSessionCookie('https://localhost/dashboard', $sessionA)->assertRedirect('/login');
    }

    public function test_password_reset_terminates_all_active_sessions_and_database_rows(): void
    {
        Notification::fake();
        Config::set('session.driver', 'database');

        $initialPass = Str::random(16);
        $newPass = Str::random(16);
        $user = User::factory()->create([
            'password' => Hash::make($initialPass),
            'remember_token' => Str::random(24),
        ]);
        $oldRemember = $user->remember_token;

        $sessionId = $this->loginFreshSession($user, $initialPass);
        $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $user->id]);

        $this->resetClientContext();
        $this->withCookies([])->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, CustomPasswordResetNotification::class, function ($notification) use ($user, $newPass) {
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => $newPass,
                'password_confirmation' => $newPass,
            ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

            return true;
        });

        $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertNotSame($oldRemember, $user->fresh()->remember_token);
        $this->getWithSessionCookie('https://localhost/dashboard', $sessionId)->assertRedirect('/login');
    }

    public function test_admin_updating_another_users_password_terminates_target_user_sessions(): void
    {
        Config::set('session.driver', 'database');

        Permission::firstOrCreate(['name' => 'users.edit', 'guard_name' => 'web']);
        $superRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $superRole->givePermissionTo('users.edit');
        $staffRole = Role::firstOrCreate(['name' => 'Staf Desa', 'guard_name' => 'web']);

        $admin = User::factory()->create(['password' => Hash::make(Str::random(16))]);
        $admin->assignRole($superRole);

        $targetPass = Str::random(16);
        $targetNextPass = Str::random(16);
        $target = User::factory()->create([
            'password' => Hash::make($targetPass),
            'remember_token' => Str::random(24),
        ]);
        $oldRemember = $target->remember_token;
        $target->assignRole($staffRole);

        $targetSession = $this->loginFreshSession($target, $targetPass);
        $this->assertDatabaseHas('sessions', ['id' => $targetSession, 'user_id' => $target->id]);

        $this->resetClientContext();
        $this->actingAs($admin)
            ->withSession([
                'auth.step_up_user_id' => $admin->id,
                'auth.step_up_totp_at' => now()->timestamp,
                'auth.step_up_strict_at' => now()->timestamp,
            ])
            ->put(route('settings.users.update', $target), [
                'name' => $target->name,
                'email' => $target->email,
                'password' => $targetNextPass,
                'password_confirmation' => $targetNextPass,
                'role' => $staffRole->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => $targetSession]);
        $this->assertNotSame($oldRemember, $target->fresh()->remember_token);
        $this->getWithSessionCookie('https://localhost/dashboard', $targetSession)->assertRedirect('/login');
    }

    public function test_reset_token_expires_after_15_minutes_and_responses_do_not_enumerate_accounts(): void
    {
        Notification::fake();

        $this->assertSame(15, config('auth.passwords.users.expire'));
        $this->assertSame(60, config('auth.passwords.users.throttle'));

        $user = User::factory()->create(['email' => 'warga.reset@example.test']);

        // 1. Forgot-password mengembalikan status seragam untuk email ada vs tidak ada (dan saat broker throttle 60s)
        $unknownResp = $this->post('/forgot-password', ['email' => 'tidak.ada@example.test']);
        $unknownResp->assertSessionHasNoErrors();
        $unknownStatus = session('status');

        $knownResp = $this->post('/forgot-password', ['email' => $user->email]);
        $knownResp->assertSessionHasNoErrors();
        $knownStatus = session('status');

        $this->assertNotEmpty($unknownStatus);
        $this->assertSame($unknownStatus, $knownStatus);

        // Permintaan kedua berturut-turut untuk email terdaftar memicu broker throttle (60s), tetap tanpa membocorkan eksistensi
        $throttledKnown = $this->post('/forgot-password', ['email' => $user->email]);
        $throttledKnown->assertSessionHasNoErrors();
        $this->assertSame($knownStatus, session('status'));

        // 2. Reset-password mengembalikan pesan error seragam untuk email tidak terdaftar vs token salah
        $candidateReset = Str::random(16);
        $unknownReset = $this->post('/reset-password', [
            'token' => 'token-ngasal-123',
            'email' => 'tidak.ada@example.test',
            'password' => $candidateReset,
            'password_confirmation' => $candidateReset,
        ]);
        $unknownReset->assertSessionHasErrors('email');
        $unknownResetErr = session('errors')->first('email');

        $badTokenReset = $this->post('/reset-password', [
            'token' => 'token-ngasal-123',
            'email' => $user->email,
            'password' => $candidateReset,
            'password_confirmation' => $candidateReset,
        ]);
        $badTokenReset->assertSessionHasErrors('email');
        $badTokenErr = session('errors')->first('email');

        $this->assertSame($unknownResetErr, $badTokenErr);

        // 3. Token valid kedaluwarsa setelah > 15 menit
        Notification::assertSentTo($user, CustomPasswordResetNotification::class, function ($notification) use ($user) {
            $this->travel(16)->minutes();
            $expiredAttempt = Str::random(16);

            $expiredResp = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => $expiredAttempt,
                'password_confirmation' => $expiredAttempt,
            ]);
            $expiredResp->assertSessionHasErrors('email');

            return true;
        });
    }

    public function test_forgot_and_reset_password_routes_enforce_rate_limit(): void
    {
        Notification::fake();
        $clientServer = ['REMOTE_ADDR' => '198.51.100.66'];
        $dummyResetInput = Str::random(16);

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables($clientServer)
                ->post('/forgot-password', ['email' => "anon{$i}@example.test"])
                ->assertRedirect();
        }
        $this->withServerVariables($clientServer)
            ->post('/forgot-password', ['email' => 'anon6@example.test'])
            ->assertStatus(429);

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables($clientServer)
                ->post('/reset-password', [
                    'token' => 'invalid',
                    'email' => "anon{$i}@example.test",
                    'password' => $dummyResetInput,
                    'password_confirmation' => $dummyResetInput,
                ])
                ->assertRedirect();
        }
        $this->withServerVariables($clientServer)
            ->post('/reset-password', [
                'token' => 'invalid',
                'email' => 'anon6@example.test',
                'password' => $dummyResetInput,
                'password_confirmation' => $dummyResetInput,
            ])
            ->assertStatus(429);
    }
}
