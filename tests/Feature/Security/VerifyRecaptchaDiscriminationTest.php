<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\VerifyRecaptcha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class VerifyRecaptchaDiscriminationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.recaptcha.enabled', true);
        Config::set('services.recaptcha.driver', 'mock');
    }

    /**
     * Request dengan header X-Recaptcha-V3-Token dan body recaptcha_token
     * wajib dievaluasi sebagai token V3, BUKAN dicuri menjadi V2.
     */
    public function test_v3_header_with_body_token_is_discriminated_as_v3(): void
    {
        $middleware = new VerifyRecaptcha;

        $request = Request::create('/api/v1/search-penduduk', 'POST', [
            'nik' => '3201123456789012',
            'recaptcha_token' => 'mock-captcha-valid-token',
        ]);
        $request->headers->set('X-Recaptcha-V3-Token', 'mock-captcha-valid-token');
        $request->headers->set('Accept', 'application/json');

        $executed = false;
        $response = $middleware->handle($request, function ($req) use (&$executed) {
            $executed = true;

            return response()->json(['success' => true]);
        });

        $this->assertTrue($executed);
        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * Request dengan header X-Recaptcha-Token wajib dievaluasi sebagai V2.
     */
    public function test_v2_header_is_discriminated_as_v2(): void
    {
        $middleware = new VerifyRecaptcha;

        $request = Request::create('/api/v1/surat-pengajuan', 'POST', [
            'nik' => '3201123456789012',
        ]);
        $request->headers->set('X-Recaptcha-Token', 'mock-captcha-valid-token');
        $request->headers->set('Accept', 'application/json');

        $executed = false;
        $response = $middleware->handle($request, function ($req) use (&$executed) {
            $executed = true;

            return response()->json(['success' => true]);
        }, 'v2');

        $this->assertTrue($executed);
        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * Request dengan g-recaptcha-response pada generic route wajib dievaluasi sebagai V2.
     */
    public function test_g_recaptcha_response_is_discriminated_as_v2(): void
    {
        $middleware = new VerifyRecaptcha;

        $request = Request::create('/login', 'POST', [
            'g-recaptcha-response' => 'mock-captcha-valid-token',
        ]);
        $request->headers->set('Accept', 'application/json');

        $executed = false;
        $response = $middleware->handle($request, function ($req) use (&$executed) {
            $executed = true;

            return response()->json(['success' => true]);
        });

        $this->assertTrue($executed);
        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * Request tanpa token sama sekali wajib ditolak 403 RECAPTCHA_REQUIRED.
     */
    public function test_missing_token_returns_403_recaptcha_required(): void
    {
        $middleware = new VerifyRecaptcha;

        $request = Request::create('/api/v1/search-penduduk', 'POST', [
            'nik' => '3201123456789012',
        ]);
        $request->headers->set('Accept', 'application/json');

        $executed = false;
        $response = $middleware->handle($request, function ($req) use (&$executed) {
            $executed = true;

            return response()->json(['success' => true]);
        });

        $this->assertFalse($executed);
        $this->assertSame(403, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertSame('RECAPTCHA_REQUIRED', $data['error']);
    }

    /**
     * Jika RECAPTCHA_ENABLED=false, seluruh verifikasi di-bypass.
     */
    public function test_disabled_recaptcha_bypasses_check(): void
    {
        Config::set('services.recaptcha.enabled', false);
        $middleware = new VerifyRecaptcha;

        $request = Request::create('/api/v1/search-penduduk', 'POST', [
            'nik' => '3201123456789012',
        ]);

        $executed = false;
        $response = $middleware->handle($request, function ($req) use (&$executed) {
            $executed = true;

            return response()->json(['success' => true]);
        });

        $this->assertTrue($executed);
        $this->assertSame(200, $response->getStatusCode());
    }
}
