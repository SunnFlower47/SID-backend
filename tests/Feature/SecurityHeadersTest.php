<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_routes_contain_standard_security_headers()
    {
        $response = $this->get('/');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-XSS-Protection', '1; mode=block');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Content-Security-Policy');
    }

    public function test_csp_allows_local_seaweedfs_only_in_non_production(): void
    {
        $response = $this->get('/');
        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('http://127.0.0.1:8333', $csp);
        $this->assertStringContainsString('http://localhost:8333', $csp);

        $this->app->detectEnvironment(fn () => 'production');
        $prodResponse = $this->get('/');
        $prodCsp = (string) $prodResponse->headers->get('Content-Security-Policy');

        $this->assertStringNotContainsString('http://127.0.0.1:8333', $prodCsp);
        $this->assertStringNotContainsString('http://localhost:8333', $prodCsp);
    }

    public function test_production_csp_omits_unsafe_inline_eval_and_enforces_strict_directives(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $response = $this->get('/login');
        $response->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');

        preg_match('/script-src\s+([^;]+)/', $csp, $scriptMatch);
        $scriptSrc = $scriptMatch[1] ?? '';

        $this->assertNotEmpty($scriptSrc);
        $this->assertMatchesRegularExpression("/'nonce-[A-Za-z0-9+\/=]+'/", $scriptSrc);
        $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc);
        $this->assertStringNotContainsString("'unsafe-eval'", $scriptSrc);
        $this->assertStringNotContainsString('localhost:5173', $scriptSrc);
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $scriptSrc);

        $this->assertStringContainsString("script-src-attr 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);

        preg_match("/'nonce-([A-Za-z0-9+\/=]+)'/", $scriptSrc, $nonceMatch);
        $nonce = $nonceMatch[1] ?? '';
        $this->assertNotEmpty($nonce);
        $response->assertSee('nonce="'.$nonce.'"', false);

        // Pastikan halaman admin yang sudah login (/dashboard & /berita) merender HTML 200 dengan skrip ber-nonce
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        foreach (['/dashboard', '/berita', '/penduduk'] as $path) {
            $adminResponse = $this->actingAs($user)->get($path);
            $adminResponse->assertOk();
            $adminCsp = (string) $adminResponse->headers->get('Content-Security-Policy');
            preg_match("/script-src [^;]*'nonce-([A-Za-z0-9+\/=]+)'/", $adminCsp, $adminNonceMatch);
            $adminNonce = $adminNonceMatch[1] ?? '';
            $this->assertNotEmpty($adminNonce, "Nonce harus ada di CSP untuk {$path}");
            $adminResponse->assertSee('nonce="'.$adminNonce.'"', false);
        }
    }
}
