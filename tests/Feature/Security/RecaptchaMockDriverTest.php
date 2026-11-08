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
}
