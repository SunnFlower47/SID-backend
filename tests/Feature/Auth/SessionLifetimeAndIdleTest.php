<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SessionLifetimeAndIdleTest extends TestCase
{
    use RefreshDatabase;

    private function simulateFreshHttpGet(string $uri, string $sessionId): TestResponse
    {
        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        Auth::forgetGuards();

        return $this->withCookie(config('session.cookie'), $sessionId)->get($uri);
    }

    public function test_session_configuration_and_env_example_align_with_60m_strict_policy(): void
    {
        $this->assertSame(60, config('session.lifetime'));
        $this->assertSame(720, config('session.absolute_lifetime'));
        $this->assertTrue((bool) config('session.encrypt'));
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertTrue((bool) config('session.secure'));
        $this->assertSame('strict', config('session.same_site'));

        $envExample = (string) file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('SESSION_LIFETIME=60', $envExample);
        $this->assertStringContainsString('SESSION_SAME_SITE=strict', $envExample);
        $this->assertStringContainsString('ADMIN_SESSION_ABSOLUTE_MINUTES=720', $envExample);
    }

    public function test_session_lifetime_acts_as_sliding_idle_timeout_without_extra_idle_middleware(): void
    {
        Config::set('session.driver', 'database');
        Config::set('session.lifetime', 60);
        Config::set('session.absolute_lifetime', 720);

        $this->freezeTime();
        $user = User::factory()->create();

        $this->post('https://localhost/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $sessionId = session()->getId();

        // Aktif pada menit ke-45 -> sesi masih valid dan timer diam ter-reset
        $this->travel(45)->minutes();
        $this->simulateFreshHttpGet('https://localhost/dashboard', $sessionId)->assertOk();

        // Aktif lagi 45 menit kemudian (total 90m sejak login, 45m sejak aktivitas terakhir) -> masih valid
        $this->travel(45)->minutes();
        $this->simulateFreshHttpGet('https://localhost/dashboard', $sessionId)->assertOk();

        // Pastikan baris sessions memiliki last_activity terbaru (sliding)
        $row = DB::table('sessions')->where('id', $sessionId)->first();
        $this->assertNotNull($row);
        $this->assertSame(now()->timestamp, (int) $row->last_activity);

        // Diam 61 menit tanpa aktivitas -> melewati SESSION_LIFETIME=60, sesi kedaluwarsa
        $this->travel(61)->minutes();
        $this->simulateFreshHttpGet('https://localhost/dashboard', $sessionId)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_absolute_session_lifetime_logs_out_active_user_after_720_minutes(): void
    {
        Config::set('session.driver', 'database');
        Config::set('session.lifetime', 60);
        Config::set('session.absolute_lifetime', 720);

        $this->freezeTime();
        $user = User::factory()->create();

        $this->post('https://localhost/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $sessionId = session()->getId();

        // Simulasikan pengguna terus aktif tiap 55 menit hingga menit ke-715 (belum melebihi batas absolut)
        for ($step = 1; $step <= 13; $step++) {
            $this->travel(55)->minutes();
            $this->simulateFreshHttpGet('https://localhost/dashboard', $sessionId)->assertOk();
        }

        // 10 menit kemudian -> total umur sesi 725 menit (>= 720) walau idle baru 10 menit
        $this->travel(10)->minutes();
        $this->simulateFreshHttpGet('https://localhost/dashboard', $sessionId)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_absolute_session_lifetime_can_be_disabled_when_set_to_zero(): void
    {
        Config::set('session.driver', 'database');
        Config::set('session.lifetime', 60);
        Config::set('session.absolute_lifetime', 0);

        $this->freezeTime();
        $user = User::factory()->create();

        $this->post('https://localhost/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $sessionId = session()->getId();

        for ($step = 1; $step <= 14; $step++) {
            $this->travel(55)->minutes();
            $this->simulateFreshHttpGet('https://localhost/dashboard', $sessionId)->assertOk();
        }

        $this->assertAuthenticatedAs($user);
    }
}
