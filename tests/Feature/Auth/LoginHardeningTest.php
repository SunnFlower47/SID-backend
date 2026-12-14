<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class LoginHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        RateLimiter::clear('login-ip|127.0.0.1');
        parent::tearDown();
    }

    public function test_login_returns_uniform_failed_message_for_short_password_and_unknown_email(): void
    {
        $user = User::factory()->create(['email' => 'operator@example.test']);
        $shortInput = Str::random(7);

        // Password kurang dari 12 karakter (atau 8 karakter) tidak ditolak rule panjang, melainkan gagal kredensial seragam
        $shortKnown = $this->post('/login', [
            'email' => $user->email,
            'password' => $shortInput,
        ]);
        $shortKnown->assertSessionHasErrors('email');
        $msgKnown = session('errors')->first('email');

        $shortUnknown = $this->post('/login', [
            'email' => 'tidakada@example.test',
            'password' => $shortInput,
        ]);
        $shortUnknown->assertSessionHasErrors('email');
        $msgUnknown = session('errors')->first('email');

        $this->assertSame(__('auth.failed'), $msgKnown);
        $this->assertSame($msgKnown, $msgUnknown);
    }

    public function test_lockout_trigger_and_message_are_identical_for_existing_and_non_existing_emails(): void
    {
        $this->freezeTime();

        Config::set('auth.login_throttle.email_ip_max', 5);
        Config::set('auth.login_throttle.ip_max', 50);

        $existing = User::factory()->create(['email' => 'ada@example.test']);
        $nonExistingEmail = 'belumterdaftar@example.test';
        $wrongAttempt = Str::random(14);

        foreach ([$existing->email, $nonExistingEmail] as $targetEmail) {
            for ($i = 0; $i < 5; $i++) {
                $this->post('/login', [
                    'email' => $targetEmail,
                    'password' => $wrongAttempt,
                ])->assertSessionHasErrors('email');
                $this->assertSame(__('auth.failed'), session('errors')->first('email'));
            }
        }

        // Percobaan ke-6 memicu lockout identik untuk keduanya
        $lockedExisting = $this->post('/login', [
            'email' => $existing->email,
            'password' => $wrongAttempt,
        ]);
        $existingMsg = session('errors')->first('email');

        $lockedUnknown = $this->post('/login', [
            'email' => $nonExistingEmail,
            'password' => $wrongAttempt,
        ]);
        $unknownMsg = session('errors')->first('email');

        $this->assertNotSame(__('auth.failed'), $existingMsg);
        $this->assertSame($existingMsg, $unknownMsg);
    }

    public function test_global_per_ip_throttle_blocks_password_spraying_across_different_emails(): void
    {
        Config::set('auth.login_throttle.email_ip_max', 5);
        Config::set('auth.login_throttle.ip_max', 30);
        $sprayInput = Str::random(14);

        // 30 percobaan gagal dengan 30 email berbeda dari IP 127.0.0.1
        for ($i = 1; $i <= 30; $i++) {
            $this->post('/login', [
                'email' => "spray{$i}@example.test",
                'password' => $sprayInput,
            ])->assertSessionHasErrors('email');
            $this->assertSame(__('auth.failed'), session('errors')->first('email'));
        }

        // Email baru ke-31 langsung ditolak karena batas per-IP 30/menit tercapai
        $this->post('/login', [
            'email' => 'spray31@example.test',
            'password' => $sprayInput,
        ])->assertSessionHasErrors('email');

        $blockedMsg = session('errors')->first('email');
        $this->assertNotSame(__('auth.failed'), $blockedMsg);
    }

    public function test_auth_activity_log_records_user_id_or_email_hmac_without_raw_unknown_email_or_password(): void
    {
        Config::set('auth.login_throttle.email_ip_max', 2);

        $existing = User::factory()->create(['email' => 'terdaftar@example.test']);
        $unknownEmail = 'rahasia.tidak.ada@example.test';
        $submittedInput = Str::random(20);

        // 1. Kegagalan + lockout pada akun terdaftar
        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', [
                'email' => $existing->email,
                'password' => $submittedInput,
            ]);
        }

        // 2. Kegagalan + lockout pada email tidak terdaftar
        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', [
                'email' => $unknownEmail,
                'password' => $submittedInput,
            ]);
        }

        $logs = Activity::where('log_name', 'auth')->get();
        $this->assertGreaterThanOrEqual(6, $logs->count());

        $serializedLogs = $logs->toJson();
        $this->assertStringNotContainsString($submittedInput, $serializedLogs);
        $this->assertStringNotContainsString($unknownEmail, $serializedLogs);

        $existingFailed = $logs->first(fn ($item) => $item->getExtraProperty('event') === 'login_failed'
            && $item->getExtraProperty('user_id') === $existing->id);
        $this->assertNotNull($existingFailed);
        $this->assertSame('127.0.0.1', $existingFailed->getExtraProperty('ip'));
        $this->assertNotEmpty($existingFailed->getExtraProperty('occurred_at'));

        $unknownLocked = $logs->first(fn ($item) => $item->getExtraProperty('event') === 'login_locked'
            && $item->getExtraProperty('email_hmac') !== null);
        $this->assertNotNull($unknownLocked);
        $this->assertSame(64, strlen((string) $unknownLocked->getExtraProperty('email_hmac')));
        $this->assertNull($unknownLocked->getExtraProperty('user_id'));
    }

    public function test_spoofed_x_forwarded_for_from_untrusted_ip_cannot_bypass_rate_limit(): void
    {
        Config::set('auth.login_throttle.email_ip_max', 2);
        $targetEmail = 'victim@example.test';
        $untrustedRemoteAddr = '198.51.100.77';
        $spoofTestInput = Str::random(12);

        // Penyerang mencoba rotasi header X-Forwarded-For setiap request
        $this->withServerVariables(['REMOTE_ADDR' => $untrustedRemoteAddr])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.1'])
            ->post('/login', ['email' => $targetEmail, 'password' => $spoofTestInput])
            ->assertSessionHasErrors('email');

        $this->withServerVariables(['REMOTE_ADDR' => $untrustedRemoteAddr])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.2'])
            ->post('/login', ['email' => $targetEmail, 'password' => $spoofTestInput])
            ->assertSessionHasErrors('email');

        // Percobaan ke-3 dari REMOTE_ADDR yang sama walau X-Forwarded-For berubah tetap terkena lockout!
        $this->withServerVariables(['REMOTE_ADDR' => $untrustedRemoteAddr])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.3'])
            ->post('/login', ['email' => $targetEmail, 'password' => $spoofTestInput])
            ->assertSessionHasErrors('email');

        $this->assertNotSame(__('auth.failed'), session('errors')->first('email'));

        RateLimiter::clear($targetEmail.'|'.$untrustedRemoteAddr);
        RateLimiter::clear('login-ip|'.$untrustedRemoteAddr);
    }

    public function test_remember_me_is_disabled_even_when_remember_payload_is_sent(): void
    {
        $user = User::factory()->create(['remember_token' => null]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'remember' => true,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertNull($user->fresh()->remember_token);

        $recallerPrefix = Auth::guard('web')->getRecallerName();
        $cookieNames = array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies());
        $this->assertNotContains($recallerPrefix, $cookieNames);

        $loginComponent = file_get_contents(resource_path('js/Pages/Auth/Login.jsx'));
        $this->assertStringNotContainsString('Ingat saya', (string) $loginComponent);
        $this->assertStringNotContainsString("setData('remember'", (string) $loginComponent);
    }
}
