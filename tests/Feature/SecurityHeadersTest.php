<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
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
}
