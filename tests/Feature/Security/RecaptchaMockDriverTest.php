<?php

namespace Tests\Feature\Security;

use App\Helpers\RecaptchaHelper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use RuntimeException;
use Tests\TestCase;

class RecaptchaMockDriverTest extends TestCase
{
    /**
     * Driver mock HANYA diizinkan di local atau testing.
     * Di production, percobaan mengaktifkan mock wajib melempar RuntimeException.
     */
    public function test_mock_driver_strictly_forbidden_in_production(): void
    {
        Config::set('services.recaptcha.driver', 'mock');

        // Simulasi environment production
        App::detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('CRITICAL SECURITY ALERT: RECAPTCHA_DRIVER=mock is forbidden in production/staging environments.');

        RecaptchaHelper::verifyV2('mock-captcha-valid-token');
    }

    /**
     * Driver mock bekerja di environment testing:
     * - Token valid diterima
     * - Token invalid ditolak
     */
    public function test_mock_driver_evaluates_tokens_in_testing_environment(): void
    {
        Config::set('services.recaptcha.driver', 'mock');

        // Pastikan environment testing
        $this->assertTrue(app()->environment('testing'));

        // 1. Token valid v2 & v3
        $this->assertTrue(RecaptchaHelper::verifyV2('mock-captcha-valid-token'));
        $this->assertTrue(RecaptchaHelper::verifyV3('mock-captcha-valid-token'));
        $this->assertTrue(RecaptchaHelper::verifyV2('mock-valid-abc123'));
        $this->assertTrue(RecaptchaHelper::verifyV3('mock-valid-xyz789'));

        // 2. Token invalid ditolak
        $this->assertFalse(RecaptchaHelper::verifyV2('random-invalid-token'));
        $this->assertFalse(RecaptchaHelper::verifyV3('random-invalid-token'));
        $this->assertFalse(RecaptchaHelper::verifyV2(''));
        $this->assertFalse(RecaptchaHelper::verifyV3(''));
    }

    /**
     * Driver mock di environment local:
     * Menerima token non-empty apapun (misal token Google dari browser di localhost),
     * kecuali token diawali 'mock-invalid' untuk pengujian skenario error.
     */
    public function test_mock_driver_in_local_environment_accepts_browser_tokens(): void
    {
        Config::set('services.recaptcha.driver', 'mock');
        App::detectEnvironment(fn () => 'local');

        // Token browser Google atau token acak diterima di local mode
        $this->assertTrue(RecaptchaHelper::verifyV2('browser-google-token-from-localhost'));
        $this->assertTrue(RecaptchaHelper::verifyV3('browser-google-token-from-localhost'));

        // Token yang diawali mock-invalid tetap ditolak untuk simulasi gagal
        $this->assertFalse(RecaptchaHelper::verifyV2('mock-invalid-token'));
        $this->assertFalse(RecaptchaHelper::verifyV3('mock-invalid-token'));

        // Token kosong tetap ditolak
        $this->assertFalse(RecaptchaHelper::verifyV2(''));
        $this->assertFalse(RecaptchaHelper::verifyV3(''));
    }
}
