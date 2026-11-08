<?php

namespace Tests\Feature\Security;

use App\Services\Security\ProxySignatureV2;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected string $keyId = 'v1';

    protected string $secretKey = 'mock-super-secret-key-at-least-32-chars-long-12345';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        Config::set('proxy.keys', [$this->keyId => $this->secretKey]);
        Config::set('proxy.default_key_id', $this->keyId);
        Config::set('services.recaptcha.enabled', true);
        Config::set('services.recaptcha.driver', 'mock');
    }

    protected function signHeaders(string $body, string $clientIp = '203.0.113.88'): array
    {
        $timestamp = time();
        $nonce = bin2hex(random_bytes(12));
        $bodySha256 = ProxySignatureV2::hashBody($body);
        $canonical = ProxySignatureV2::buildCanonicalString(
            'POST',
            '/api/proxy/v1/chat',
            '',
            (string) $timestamp,
            $nonce,
            $clientIp,
            $bodySha256,
            'raw'
        );
        $signature = ProxySignatureV2::calculateSignature($canonical, $this->secretKey);

        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_KEY_ID' => $this->keyId,
            'HTTP_X_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_NONCE' => $nonce,
            'HTTP_X_CLIENT_IP' => $clientIp,
            'HTTP_X_CONTENT_SHA256' => $bodySha256,
            'HTTP_X_BODY_MODE' => 'raw',
            'HTTP_X_SIGNATURE' => $signature,
        ];
    }

    /**
     * 1. Request chat tanpa token CAPTCHA wajib ditolak 403
     */
    public function test_chat_without_captcha_is_rejected_403(): void
    {
        $body = json_encode([
            'message' => 'Halo min, bagaimana cara membuat surat keterangan usaha?',
        ]);
        $headers = $this->signHeaders($body);

        $response = $this->call('POST', '/api/proxy/v1/chat', [], [], [], $headers, $body);

        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
            'error' => 'RECAPTCHA_V3_FAILED',
        ]);
    }

    /**
     * 2. Request chat dengan input pesan melebihi batas panjang (500 karakter) ditolak 422
     */
    public function test_chat_exceeding_max_input_length_is_rejected_422(): void
    {
        $tooLongMessage = str_repeat('A', 501);
        $body = json_encode([
            'message' => $tooLongMessage,
            'recaptcha_token' => 'mock-captcha-valid-token',
        ]);
        $headers = $this->signHeaders($body);
        $headers['HTTP_X_RECAPTCHA_V3_TOKEN'] = 'mock-captcha-valid-token';

        $response = $this->call('POST', '/api/proxy/v1/chat', [], [], [], $headers, $body);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['message']);
    }

    /**
     * 3. Request chat dengan riwayat melebihi 10 item ditolak 422
     */
    public function test_chat_exceeding_max_history_items_is_rejected_422(): void
    {
        $tooManyHistory = [];
        for ($i = 0; $i < 11; $i++) {
            $tooManyHistory[] = [
                'role' => 'user',
                'text' => "History item {$i}",
            ];
        }

        $body = json_encode([
            'message' => 'Pertanyaan warga singkat',
            'history' => $tooManyHistory,
            'recaptcha_token' => 'mock-captcha-valid-token',
        ]);
        $headers = $this->signHeaders($body);
        $headers['HTTP_X_RECAPTCHA_V3_TOKEN'] = 'mock-captcha-valid-token';

        $response = $this->call('POST', '/api/proxy/v1/chat', [], [], [], $headers, $body);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['history']);
    }

    /**
     * 4. Request chat valid lolos validasi input dan memotong respons maks 2000 karakter
     */
    public function test_chat_valid_request_processes_and_truncates_large_response(): void
    {
        Config::set('services.gemini.key', 'fake-gemini-test-key');

        $largeAiText = str_repeat('Jawaban resmi desa cibatu ', 150); // ~4000 karakter
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => $largeAiText],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $body = json_encode([
            'message' => 'Bagaimana syarat membuat surat keterangan usaha?',
            'recaptcha_token' => 'mock-captcha-valid-token',
        ]);
        $headers = $this->signHeaders($body);
        $headers['HTTP_X_RECAPTCHA_V3_TOKEN'] = 'mock-captcha-valid-token';

        $response = $this->call('POST', '/api/proxy/v1/chat', [], [], [], $headers, $body);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertTrue($data['success']);
        $this->assertLessThanOrEqual(2000, mb_strlen($data['message']));
    }
}
