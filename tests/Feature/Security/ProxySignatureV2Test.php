<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\CaptchaVerificationMiddleware;
use App\Services\Security\ProxySignatureV2;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class ProxySignatureV2Test extends TestCase
{
    use RefreshDatabase;

    protected string $testKeyId = 'test-key-id-primary';

    protected string $testSecretKey = 'mock-super-secret-key-at-least-32-chars-long-12345';

    protected string $secondaryKeyId = 'test-key-id-secondary';

    protected string $secondarySecretKey = 'mock-second-secret-key-at-least-32-chars-long-67890';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Config::set('proxy.keys', [
            $this->testKeyId => $this->testSecretKey,
            $this->secondaryKeyId => $this->secondarySecretKey,
        ]);
        Config::set('proxy.default_key_id', $this->testKeyId);
        Config::set('proxy.tolerance_seconds', 60);
        Config::set('proxy.nonce_ttl', 120);
    }

    /**
     * Helper untuk membuat header V2 yang valid
     */
    protected function generateHeaders(
        string $method,
        string $path,
        array $queryParams = [],
        string $body = '',
        ?int $timestamp = null,
        ?string $nonce = null,
        string $clientIp = '203.0.113.50',
        ?string $keyId = null,
        ?string $secretKey = null
    ): array {
        $keyId = $keyId ?? $this->testKeyId;
        $secretKey = $secretKey ?? $this->testSecretKey;
        $timestamp = $timestamp ?? time();
        $nonce = $nonce ?? bin2hex(random_bytes(12)); // 24 chars >= 22
        $bodySha256 = ProxySignatureV2::hashBody($body);
        $canonicalQuery = ProxySignatureV2::buildCanonicalQuery($queryParams);

        $canonicalString = ProxySignatureV2::buildCanonicalString(
            $method,
            $path,
            $canonicalQuery,
            (string) $timestamp,
            $nonce,
            $clientIp,
            $bodySha256
        );

        $signature = ProxySignatureV2::calculateSignature($canonicalString, $secretKey);

        return [
            'HTTP_X_KEY_ID' => $keyId,
            'HTTP_X_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_NONCE' => $nonce,
            'HTTP_X_CLIENT_IP' => $clientIp,
            'HTTP_X_CONTENT_SHA256' => $bodySha256,
            'HTTP_X_SIGNATURE' => $signature,
        ];
    }

    /**
     * 1. Verifikasi kecocokan matematis dengan docs/proxy-signature-test-vectors.json
     */
    public function test_matches_official_test_vectors(): void
    {
        $vectorsPath = base_path('docs/proxy-signature-test-vectors.json');
        $this->assertFileExists($vectorsPath);

        $vectorData = json_decode(file_get_contents($vectorsPath), true);
        $this->assertIsArray($vectorData);
        $this->assertSame('CIBATU-PROXY-V2', $vectorData['version']);

        $keyId = $vectorData['test_key_id'];
        $secretKey = $vectorData['test_secret_key'];
        $timestamp = (string) $vectorData['timestamp'];
        $nonce = $vectorData['nonce'];
        $clientIp = $vectorData['client_ip'];

        foreach ($vectorData['cases'] as $case) {
            $method = $case['request']['method'];
            $path = $case['request']['path'];
            $query = $case['request']['query'];
            $body = $case['request']['body'];

            // Verifikasi Canonical Query
            $canonicalQuery = ProxySignatureV2::buildCanonicalQuery($query);
            $this->assertSame($case['canonical']['canonical_query'], $canonicalQuery, "Mismatch canonical query in {$case['case_id']}");

            // Verifikasi Hash Body
            $bodySha256 = ProxySignatureV2::hashBody($body);
            $this->assertSame($case['canonical']['body_sha256'], $bodySha256, "Mismatch body SHA256 in {$case['case_id']}");

            // Verifikasi Canonical String
            $canonicalString = ProxySignatureV2::buildCanonicalString(
                $method,
                $path,
                $canonicalQuery,
                $timestamp,
                $nonce,
                $clientIp,
                $bodySha256
            );
            $this->assertSame($case['canonical']['canonical_string'], $canonicalString, "Mismatch canonical string in {$case['case_id']}");

            // Verifikasi Signature Hex
            $signature = ProxySignatureV2::calculateSignature($canonicalString, $secretKey);
            $this->assertSame($case['expected_headers']['X-Signature'], $signature, "Mismatch signature in {$case['case_id']}");
        }
    }

    /**
     * 2. Edge Case: Missing required headers ditolak 401
     */
    public function test_rejects_missing_required_headers(): void
    {
        $requiredHeaders = [
            'HTTP_X_KEY_ID',
            'HTTP_X_TIMESTAMP',
            'HTTP_X_NONCE',
            'HTTP_X_CLIENT_IP',
            'HTTP_X_CONTENT_SHA256',
            'HTTP_X_SIGNATURE',
        ];

        foreach ($requiredHeaders as $missingHeader) {
            $headers = $this->generateHeaders('GET', '/api/proxy/v1/berita');
            unset($headers[$missingHeader]);

            $response = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headers);
            $response->assertStatus(401);
            $response->assertJson(['message' => 'Unauthorized']);
        }
    }

    /**
     * 3. Edge Case: Unknown Key Id ditolak 401
     */
    public function test_rejects_unknown_key_id(): void
    {
        $headers = $this->generateHeaders(
            'GET',
            '/api/proxy/v1/berita',
            [],
            '',
            null,
            null,
            '203.0.113.50',
            'key-tidak-dikenal',
            'random-secret-key-that-does-not-exist-1234'
        );

        $response = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headers);
        $response->assertStatus(401);
    }

    /**
     * 4. Edge Case: Weak Secret Key (< 32 bytes) ditolak 401
     */
    public function test_rejects_weak_secret_key(): void
    {
        Config::set('proxy.keys', ['weak-key' => 'pendek']);

        $headers = $this->generateHeaders(
            'GET',
            '/api/proxy/v1/berita',
            [],
            '',
            null,
            null,
            '203.0.113.50',
            'weak-key',
            'pendek'
        );

        $response = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headers);
        $response->assertStatus(401);
    }

    /**
     * 5. Edge Case: Expired Timestamp (> 60 detik) ditolak 401
     */
    public function test_rejects_expired_timestamp(): void
    {
        // 65 detik lalu
        $pastTime = time() - 65;
        $headersPast = $this->generateHeaders('GET', '/api/proxy/v1/berita', [], '', $pastTime);
        $responsePast = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headersPast);
        $responsePast->assertStatus(401);

        // 65 detik ke depan (jam server drift ke depan)
        $futureTime = time() + 65;
        $headersFuture = $this->generateHeaders('GET', '/api/proxy/v1/berita', [], '', $futureTime);
        $responseFuture = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headersFuture);
        $responseFuture->assertStatus(401);
    }

    /**
     * 6. Edge Case: Replay Attack (Nonce dipakai 2 kali) ditolak 401
     */
    public function test_rejects_replayed_nonce(): void
    {
        $fixedNonce = 'fixed-nonce-base64url-anti-replay-123';
        $now = time();

        $headers = $this->generateHeaders('GET', '/api/proxy/v1/berita', [], '', $now, $fixedNonce);

        // Permintaan pertama: harus lolos autentikasi proxy (bukan 401)
        $response1 = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headers);
        $this->assertNotEquals(401, $response1->getStatusCode(), 'Permintaan pertama seharusnya tidak 401');

        // Permintaan kedua dengan nonce yang sama: WAJIB 401
        $response2 = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headers);
        $response2->assertStatus(401);
        $response2->assertJson(['message' => 'Unauthorized']);
    }

    /**
     * 7. Edge Case: Tampering Query Parameter ditolak 401
     */
    public function test_rejects_tampered_query_parameters(): void
    {
        $signedQuery = ['page' => '1', 'sort' => 'terbaru'];
        $headers = $this->generateHeaders('GET', '/api/proxy/v1/berita', $signedQuery);

        // Penyerang mengubah query string dari page=1 menjadi page=999
        $tamperedQuery = ['page' => '999', 'sort' => 'terbaru'];
        $response = $this->call('GET', '/api/proxy/v1/berita', $tamperedQuery, [], [], $headers);
        $response->assertStatus(401);
    }

    /**
     * 8. Edge Case: Tampering Body Payload ditolak 401
     */
    public function test_rejects_tampered_body_payload(): void
    {
        $originalBody = json_encode(['test' => 'data_asli']);
        $headers = $this->generateHeaders('POST', '/api/proxy/v1/surat-types', [], $originalBody);

        // Penyerang memodifikasi body di perjalanan
        $tamperedBody = json_encode(['test' => 'data_palsu']);
        $response = $this->call(
            'POST',
            '/api/proxy/v1/surat-types',
            [],
            [],
            [],
            $headers,
            $tamperedBody
        );
        $response->assertStatus(401);
    }

    /**
     * 9. Dual Active Keys Rotation: Kedua kunci aktif dapat dipakai
     */
    public function test_supports_dual_active_keys_rotation(): void
    {
        // Request menggunakan kunci primer
        $headers1 = $this->generateHeaders('GET', '/api/proxy/v1/berita', [], '', null, null, '203.0.113.50', $this->testKeyId, $this->testSecretKey);
        $response1 = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headers1);
        $this->assertNotEquals(401, $response1->getStatusCode());

        // Request menggunakan kunci sekunder
        $headers2 = $this->generateHeaders('GET', '/api/proxy/v1/berita', [], '', null, null, '203.0.113.50', $this->secondaryKeyId, $this->secondarySecretKey);
        $response2 = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headers2);
        $this->assertNotEquals(401, $response2->getStatusCode());
    }

    /**
     * 10. Allowlist Check: Rute di luar allowlist ditolak 404
     */
    public function test_blocks_routes_outside_allowlist(): void
    {
        $headers = $this->generateHeaders('GET', '/api/proxy/v1/non-existent-danger-endpoint');
        $response = $this->call('GET', '/api/proxy/v1/non-existent-danger-endpoint', [], [], [], $headers);

        $response->assertStatus(404);
        $response->assertJson([
            'success' => false,
            'message' => 'Endpoint tidak ditemukan dalam daftar proxy yang diizinkan.',
        ]);
    }

    /**
     * 11. Path Traversal Check: Pola traversal ditolak 400
     */
    public function test_blocks_path_traversal_attempts(): void
    {
        $traversalPaths = [
            '/api/proxy/v1/../secret',
            '/api/proxy/v1/berita//sub',
            '/api/proxy/v1/%2e%2e/admin',
        ];

        foreach ($traversalPaths as $path) {
            $headers = $this->generateHeaders('GET', $path);
            $response = $this->call('GET', $path, [], [], [], $headers);
            $response->assertStatus(400);
            $response->assertJson([
                'success' => false,
                'message' => 'Path tidak valid.',
            ]);
        }
    }

    /**
     * 12. Rate Limit Data Personal: Throttling per IP (5/menit)
     */
    public function test_throttles_personal_data_per_ip(): void
    {
        $clientIp = '198.51.100.77';

        // Lakukan 5 request yang lolos throttling (meski validasi body captcha/nik gagal 422)
        for ($i = 1; $i <= 5; $i++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => $clientIp])
                ->postJson('/api/v1/surat-status', [
                    'nik' => '3201123456780001',
                    'nomor_surat' => '470/01/2026',
                    'recaptcha_token' => 'dummy',
                ]);
            // Pastikan bukan 429
            $this->assertNotEquals(429, $response->getStatusCode(), "Request {$i} tidak boleh di-throttle");
        }

        // Request ke-6 harus di-throttle (HTTP 429)
        $responseBlocked = $this->withServerVariables(['REMOTE_ADDR' => $clientIp])
            ->postJson('/api/v1/surat-status', [
                'nik' => '3201123456780001',
                'nomor_surat' => '470/01/2026',
                'recaptcha_token' => 'dummy',
            ]);

        $responseBlocked->assertStatus(429);
        $responseBlocked->assertJson(['success' => false]);
    }

    /**
     * 13. Rate Limit Data Personal: Throttling per NIK (10/jam)
     */
    public function test_throttles_personal_data_per_nik(): void
    {
        $targetNik = '3201123456789999';

        for ($i = 1; $i <= 10; $i++) {
            // Gunakan IP yang berbeda tiap request agar tidak kena rate limit IP (5/menit)
            $uniqueIp = "198.51.100.{$i}";

            $response = $this->withServerVariables(['REMOTE_ADDR' => $uniqueIp])
                ->postJson('/api/v1/surat-status', [
                    'nik' => $targetNik,
                    'nomor_surat' => '470/01/2026',
                    'recaptcha_token' => 'dummy',
                ]);

            $this->assertNotEquals(429, $response->getStatusCode(), "Request NIK ke-{$i} tidak boleh di-throttle");
        }

        // Request ke-11 dengan NIK yang sama harus di-throttle (HTTP 429)
        $responseBlocked = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
            ->postJson('/api/v1/surat-status', [
                'nik' => $targetNik,
                'nomor_surat' => '470/01/2026',
                'recaptcha_token' => 'dummy',
            ]);

        $responseBlocked->assertStatus(429);
        $responseBlocked->assertJson([
            'success' => false,
            'message' => 'Batas pengecekan data untuk identitas ini telah tercapai. Silakan coba kembali nanti.',
        ]);
    }

    /**
     * 14. Pesan Error Seragam pada Surat Status & Bansos (Anti-Enumerasi)
     */
    public function test_uniform_error_message_on_personal_data_not_found(): void
    {
        // Bypass captcha middleware for this specific unit verification
        $this->withoutMiddleware(CaptchaVerificationMiddleware::class);

        // Surat Status: NIK yang tidak terdaftar
        $response = $this->postJson('/api/v1/surat-status', [
            'nik' => '3201999999999999',
            'nomor_surat' => '470/999/2026',
        ]);

        $response->assertStatus(404);
        $response->assertJson([
            'success' => false,
            'message' => 'Data tidak ditemukan atau tidak sesuai.',
        ]);

        // Bansos Check: NIK yang tidak terdaftar
        $responseBansos = $this->postJson('/api/v1/bantuan-sosial/check', [
            'nik' => '3201999999999999',
            'tanggal_lahir' => '1990-01-01',
        ]);

        $responseBansos->assertStatus(404);
        $responseBansos->assertJson([
            'success' => false,
            'message' => 'Data tidak ditemukan atau tanggal lahir tidak sesuai.',
        ]);
    }
}
