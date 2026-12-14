<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_public_api_csrf_token_endpoint_is_accessible_without_auth_or_proxy_signature(): void
    {
        $response = $this->getJson('/api/v1/csrf-token');

        $response->assertOk()
            ->assertJsonStructure(['csrf_token', 'expires_at']);
    }
}
