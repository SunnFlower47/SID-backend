<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\RateLimitPersonalDataMiddleware;
use App\Models\Penduduk;
use App\Models\SuratPengajuan;
use App\Models\SuratType;
use App\Services\Security\ProxySignatureV2;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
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
        Config::set('proxy.cache_store', 'array'); // Menggunakan in-memory cache store untuk pengujian
        Config::set('proxy.rate_limit_ip_max', 30);
        Config::set('proxy.rate_limit_nik_max', 10);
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
        ?string $secretKey = null,
        string $bodyMode = 'raw',
        ?string $customBodyHash = null
    ): array {
        $keyId = $keyId ?? $this->testKeyId;
        $secretKey = $secretKey ?? $this->testSecretKey;
        $timestamp = $timestamp ?? time();
        $nonce = $nonce ?? bin2hex(random_bytes(12)); // 24 chars >= 22
        $bodySha256 = $customBodyHash ?? ProxySignatureV2::hashBody($body);
        $canonicalQuery = ProxySignatureV2::buildCanonicalQuery($queryParams);

        $canonicalString = ProxySignatureV2::buildCanonicalString(
            $method,
            $path,
            $canonicalQuery,
            (string) $timestamp,
            $nonce,
            $clientIp,
            $bodySha256,
            $bodyMode
        );

        $signature = ProxySignatureV2::calculateSignature($canonicalString, $secretKey);

        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_KEY_ID' => $keyId,
            'HTTP_X_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_NONCE' => $nonce,
            'HTTP_X_CLIENT_IP' => $clientIp,
            'HTTP_X_CONTENT_SHA256' => $bodySha256,
            'HTTP_X_BODY_MODE' => $bodyMode,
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

        $secretKey = $vectorData['test_secret_key'];
        $timestamp = (string) $vectorData['timestamp'];
        $nonce = $vectorData['nonce'];
        $clientIp = $vectorData['client_ip'];

        foreach ($vectorData['cases'] as $case) {
            $method = $case['request']['method'];
            $path = $case['request']['path'];
            $query = $case['request']['query'];
            $bodyMode = $case['request']['body_mode'] ?? 'raw';

            $canonicalQuery = ProxySignatureV2::buildCanonicalQuery($query);
            $this->assertSame($case['canonical']['canonical_query'], $canonicalQuery, "Mismatch canonical query in {$case['case_id']}");

            if ($bodyMode === 'multipart') {
                $bodySha256 = ProxySignatureV2::buildMultipartDigest(
                    $case['request']['multipart_fields'] ?? [],
                    $case['request']['multipart_files'] ?? []
                );
            } else {
                $body = $case['request']['body'] ?? '';
                $bodySha256 = ProxySignatureV2::hashBody($body);
            }
            $this->assertSame($case['canonical']['body_sha256'], $bodySha256, "Mismatch body SHA256 in {$case['case_id']}");

            $canonicalString = ProxySignatureV2::buildCanonicalString(
                $method,
                $path,
                $canonicalQuery,
                $timestamp,
                $nonce,
                $clientIp,
                $bodySha256,
                $bodyMode
            );
            $this->assertSame($case['canonical']['canonical_string'], $canonicalString, "Mismatch canonical string in {$case['case_id']}");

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
        $pastTime = time() - 65;
        $headersPast = $this->generateHeaders('GET', '/api/proxy/v1/berita', [], '', $pastTime);
        $responsePast = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headersPast);
        $responsePast->assertStatus(401);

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

        $response1 = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headers);
        $this->assertNotEquals(401, $response1->getStatusCode(), 'Permintaan pertama seharusnya tidak 401');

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
        $headers1 = $this->generateHeaders('GET', '/api/proxy/v1/berita', [], '', null, null, '203.0.113.50', $this->testKeyId, $this->testSecretKey);
        $response1 = $this->call('GET', '/api/proxy/v1/berita', [], [], [], $headers1);
        $this->assertNotEquals(401, $response1->getStatusCode());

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
     * 12. Rate Limit Personal Data: Throttling via jalur proxy dengan X-Client-Ip terverifikasi
     */
    public function test_throttles_personal_data_per_ip_via_proxy(): void
    {
        $clientIp = '198.51.100.88';
        Config::set('proxy.rate_limits.surat-status.ip_max', 5);

        // 5 request awal melalui gateway proxy dengan signature valid
        for ($i = 1; $i <= 5; $i++) {
            $body = json_encode([
                'nik' => '3201123456780001',
                'nomor_surat' => '470/01/2026',
                'recaptcha_token' => 'dummy',
            ]);
            $headers = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $body, null, null, $clientIp);
            $response = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $headers, $body);
            $this->assertNotEquals(429, $response->getStatusCode(), "Request proxy ke-{$i} tidak boleh di-throttle");
        }

        // Request ke-6 dari client IP yang sama harus di-throttle 429
        $bodyBlocked = json_encode([
            'nik' => '3201123456780001',
            'nomor_surat' => '470/01/2026',
            'recaptcha_token' => 'dummy',
        ]);
        $headersBlocked = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $bodyBlocked, null, null, $clientIp);
        $responseBlocked = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $headersBlocked, $bodyBlocked);

        $responseBlocked->assertStatus(429);
        $responseBlocked->assertJson(['success' => false]);
    }

    /**
     * 13. Rate Limit Data Personal: Throttling per NIK (10/jam)
     */
    public function test_throttles_personal_data_per_nik(): void
    {
        $targetNik = '3201123456789999';
        Config::set('proxy.rate_limit_nik_max', 10);

        for ($i = 1; $i <= 10; $i++) {
            $uniqueIp = "198.51.100.{$i}";
            $body = json_encode([
                'nik' => $targetNik,
                'nomor_surat' => '470/01/2026',
                'recaptcha_token' => 'dummy',
            ]);
            $headers = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $body, null, null, $uniqueIp);
            $response = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $headers, $body);

            $this->assertNotEquals(429, $response->getStatusCode(), "Request NIK ke-{$i} tidak boleh di-throttle");
        }

        // Request ke-11 dengan NIK yang sama harus di-throttle (HTTP 429)
        $body11 = json_encode([
            'nik' => $targetNik,
            'nomor_surat' => '470/01/2026',
            'recaptcha_token' => 'dummy',
        ]);
        $headers11 = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $body11, null, null, '198.51.100.99');
        $responseBlocked = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $headers11, $body11);

        $responseBlocked->assertStatus(429);
        $responseBlocked->assertJson([
            'success' => false,
            'message' => 'Batas percobaan gagal untuk identitas ini telah tercapai. Silakan coba kembali nanti.',
        ]);
    }

    /**
     * 13b. Bukti Korban Tidak Terkunci: Korban tetap bisa akses sukses meski penyerang mengirim percobaan gagal di bawah batas
     */
    public function test_victim_not_locked_out_when_attacker_sends_failed_attempts_below_threshold(): void
    {
        // 1. Setup data dummy warga dan pengajuan surat
        $penduduk = Penduduk::factory()->create([
            'nik' => '3201123456781111',
            'nama' => 'Warga Korban Asli',
            'tanggal_lahir' => '1992-05-10',
        ]);
        $suratType = SuratType::firstOrCreate(
            ['id' => 'surat-ket-usaha'],
            [
                'nama' => 'Surat Keterangan Usaha',
                'kode' => 'SKU',
                'is_active' => true,
            ]
        );

        $surat = SuratPengajuan::create([
            'nomor_surat' => '470/VALID/2026',
            'penduduk_id' => $penduduk->id,
            'nik_pengaju' => $penduduk->nik,
            'nama_pengaju' => $penduduk->nama,
            'jenis_surat' => $suratType->nama,
            'tanggal_surat' => date('Y-m-d'),
            'status' => 'pending',
            'keperluan' => 'Keterangan Usaha',
            'keterangan' => 'Keperluan verifikasi test',
        ]);

        Config::set('proxy.rate_limit_nik_failed_max', 10);
        Config::set('proxy.rate_limit_nik_success_max', 60);

        // 2. Penyerang mengirim 5 percobaan GAGAL (di bawah batas 10)
        for ($i = 1; $i <= 5; $i++) {
            $attackerBody = json_encode([
                'nik' => '3201123456781111',
                'nomor_surat' => "470/WRONG_{$i}/2026", // Nomor surat salah
                'recaptcha_token' => 'dummy',
            ]);
            $attackerHeaders = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $attackerBody, null, null, "198.51.200.{$i}");
            $attackerRes = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $attackerHeaders, $attackerBody);
            $attackerRes->assertStatus(404); // Gagal
        }

        // 3. Korban mengakses dengan data yang BENAR dari perangkatnya
        $victimBody = json_encode([
            'nik' => '3201123456781111',
            'nomor_surat' => '470/VALID/2026', // Nomor surat valid
            'recaptcha_token' => 'dummy',
        ]);
        $victimHeaders = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $victimBody, null, null, '203.0.113.88');
        $victimRes = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $victimHeaders, $victimBody);

        // Korban TIDAK TERKUNCI (bukan 429), melainkan mendapatkan respons sukses 200
        $this->assertNotEquals(429, $victimRes->getStatusCode(), 'Korban sah tidak boleh terkunci akibat percobaan gagal penyerang di bawah ambang batas');
        $victimRes->assertStatus(200);
        $victimRes->assertJson([
            'success' => true,
        ]);
    }

    /**
     * 14. Pesan Error Seragam pada Surat Status & Bansos (Anti-Enumerasi)
     */
    public function test_uniform_error_message_on_personal_data_not_found(): void
    {
        // Surat Status via proxy
        $bodyStatus = json_encode([
            'nik' => '3201999999999999',
            'nomor_surat' => '470/999/2026',
        ]);
        $headersStatus = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $bodyStatus);
        $response = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $headersStatus, $bodyStatus);

        $response->assertStatus(404);
        $response->assertJson([
            'success' => false,
            'message' => 'Data tidak ditemukan atau tidak sesuai.',
        ]);

        // Bansos Check via proxy
        $bodyBansos = json_encode([
            'nik' => '3201999999999999',
            'tanggal_lahir' => '1990-01-01',
        ]);
        $headersBansos = $this->generateHeaders('POST', '/api/proxy/v1/bantuan-sosial/check', [], $bodyBansos);
        $responseBansos = $this->call('POST', '/api/proxy/v1/bantuan-sosial/check', [], [], [], $headersBansos, $bodyBansos);

        $responseBansos->assertStatus(404);
        $responseBansos->assertJson([
            'success' => false,
            'message' => 'Data tidak ditemukan atau tanggal lahir tidak sesuai.',
        ]);
    }

    /**
     * 15. Keamanan Akses Langsung: SEMUA rute /api/v1 data personal menolak akses tanpa signature V2
     *     (Dites dengan header Accept: application/json maupun tanpa header Accept - WAJIB 401 dan BUKAN 302)
     */
    public function test_all_personal_routes_reject_direct_access_without_signature(): void
    {
        $personalRoutes = [
            '/api/v1/search-penduduk',
            '/api/v1/bantuan-sosial/check',
            '/api/v1/surat-pengajuan',
            '/api/v1/surat-status',
            '/api/v1/surat-history',
            '/api/v1/pengaduan/submit',
        ];

        foreach ($personalRoutes as $uri) {
            // A. Panggilan langsung DENGAN Accept: application/json tanpa signature
            $resWithAccept = $this->postJson($uri, [
                'nik' => '3201123456789012',
                'nomor_surat' => '470/01/2026',
            ]);
            $resWithAccept->assertStatus(401);
            $resWithAccept->assertJson(['message' => 'Unauthorized']);

            // B. Panggilan langsung TANPA Accept header (bukti nyata eliminasi anomali 302)
            $resWithoutAccept = $this->call('POST', $uri, [
                'nik' => '3201123456789012',
                'nomor_surat' => '470/01/2026',
            ], [], [], [
                'CONTENT_TYPE' => 'application/json',
            ]);
            $this->assertSame(401, $resWithoutAccept->getStatusCode(), "Route {$uri} tanpa signature dan tanpa Accept header wajib mengembalikan 401 (bukan 302)");
            $resWithoutAccept->assertJson(['message' => 'Unauthorized']);
        }
    }

    /**
     * 16. Bukti CAPTCHA: Wajib token untuk endpoint personal (tanpa token = 403, invalid = 403, valid = lolos)
     */
    public function test_captcha_verification_flow_on_personal_endpoints(): void
    {
        Config::set('services.recaptcha.enabled', true);

        // 1. Tanpa Token: Wajib Ditolak 403 dengan kode RECAPTCHA_REQUIRED
        $bodyNoToken = json_encode([
            'nik' => '3201123456789012',
            'nomor_surat' => '470/01/2026',
        ]);
        $headersNoToken = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $bodyNoToken);
        $resNoToken = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $headersNoToken, $bodyNoToken);
        $resNoToken->assertStatus(403);
        $resNoToken->assertJson([
            'success' => false,
            'error' => 'RECAPTCHA_REQUIRED',
        ]);

        // 2. Token Palsu / Invalid: Wajib Ditolak 403 dengan kode RECAPTCHA_FAILED
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify*' => function ($request) {
                $data = $request->data();
                if (($data['response'] ?? '') === 'valid-token-trusted-score') {
                    return Http::response([
                        'success' => true,
                        'score' => 0.9,
                        'action' => 'api_request',
                    ], 200);
                }

                return Http::response([
                    'success' => false,
                    'error-codes' => ['invalid-input-response'],
                ], 200);
            },
        ]);

        $bodyInvalidToken = json_encode([
            'nik' => '3201123456789012',
            'nomor_surat' => '470/01/2026',
            'recaptcha_token' => 'invalid-token-12345',
        ]);
        $headersInvalidToken = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $bodyInvalidToken);
        $resInvalidToken = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $headersInvalidToken, $bodyInvalidToken);
        $resInvalidToken->assertStatus(403);
        $resInvalidToken->assertJson([
            'success' => false,
            'error' => 'RECAPTCHA_FAILED',
        ]);

        // 3. Token Valid: Lolos CAPTCHA Middleware (Mencapai logic controller)
        $bodyValidToken = json_encode([
            'nik' => '3201123456789012',
            'nomor_surat' => '470/01/2026',
            'recaptcha_token' => 'valid-token-trusted-score',
        ]);
        $headersValidToken = $this->generateHeaders('POST', '/api/proxy/v1/surat-status', [], $bodyValidToken);
        $resValidToken = $this->call('POST', '/api/proxy/v1/surat-status', [], [], [], $headersValidToken, $bodyValidToken);

        // Lolos CAPTCHA: Status bukan 403 (menghasilkan 404 karena data dummy tidak ada di DB)
        $this->assertNotEquals(403, $resValidToken->getStatusCode());
        $this->assertSame(404, $resValidToken->getStatusCode());
    }

    /**
     * 17. Bukti Anti-IDOR pada POST /surat-pengajuan: Server memvalidasi kesesuaian penduduk_id dengan NIK & Tanggal Lahir
     */
    public function test_surat_pengajuan_prevents_idor_on_penduduk_id(): void
    {
        // Buat penduduk A dan penduduk B
        $pendudukA = Penduduk::factory()->create([
            'nik' => '3205010101900001',
            'tanggal_lahir' => '1990-01-01',
            'nama' => 'Warga Asli A',
        ]);

        $pendudukB = Penduduk::factory()->create([
            'nik' => '3205010101900002',
            'tanggal_lahir' => '1992-02-02',
            'nama' => 'Warga Korban B',
        ]);

        $suratType = SuratType::create([
            'id' => 'surat-ket-usaha',
            'nama' => 'Surat Keterangan Usaha',
            'kode' => 'SKU',
            'is_active' => true,
        ]);

        // Upaya IDOR: Penyerang mengirim penduduk_id milik Korban B, namun mengisi NIK milik Warga A
        $idorPayload = [
            'penduduk_id' => $pendudukB->id, // Milik korban B
            'nik' => $pendudukA->nik,        // Milik warga A
            'tanggal_lahir' => $pendudukA->tanggal_lahir,
            'surat_type' => $suratType->id,
            'nama_surat' => $suratType->nama,
            'keperluan' => 'Pengajuan Izin Usaha',
            'tanggal_surat' => date('Y-m-d'),
        ];

        $rawBody = json_encode($idorPayload);
        $headers = $this->generateHeaders('POST', '/api/proxy/v1/surat-pengajuan', [], $rawBody);
        $response = $this->call('POST', '/api/proxy/v1/surat-pengajuan', [], [], [], $headers, $rawBody);

        // Server WAJIB menolak IDOR dengan 403 Forbidden
        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
            'message' => 'Verifikasi identitas gagal. Data NIK atau Tanggal Lahir tidak sesuai dengan database kami.',
        ]);

        // Upaya Tipe Surat Tidak Valid: Wajib 422
        $invalidTypePayload = [
            'penduduk_id' => $pendudukA->id,
            'nik' => $pendudukA->nik,
            'tanggal_lahir' => $pendudukA->tanggal_lahir,
            'surat_type' => 'tipe-surat-palsu-999',
            'nama_surat' => 'Surat Palsu',
            'keperluan' => 'Pengajuan Palsu',
            'tanggal_surat' => date('Y-m-d'),
        ];
        $rawInvalid = json_encode($invalidTypePayload);
        $headersInvalid = $this->generateHeaders('POST', '/api/proxy/v1/surat-pengajuan', [], $rawInvalid);
        $resInvalidType = $this->call('POST', '/api/proxy/v1/surat-pengajuan', [], [], [], $headersInvalid, $rawInvalid);
        $resInvalidType->assertStatus(422);
        $resInvalidType->assertJson(['success' => false]);
    }

    /**
     * 18. Bukti Atomisitas Nonce: Dua permintaan bersamaan dengan nonce sama hanya 1 yang lolos
     */
    public function test_nonce_atomicity_and_concurrency(): void
    {
        $nonce = 'concurrent-atomic-nonce-base64url-999';
        $now = time();

        $headers = $this->generateHeaders('GET', '/api/proxy/v1/berita', [], '', $now, $nonce);

        // Simulasi request 1 masuk
        $request1 = Request::create('/api/proxy/v1/berita', 'GET', [], [], [], [
            'HTTP_X_KEY_ID' => $headers['HTTP_X_KEY_ID'],
            'HTTP_X_TIMESTAMP' => $headers['HTTP_X_TIMESTAMP'],
            'HTTP_X_NONCE' => $nonce,
            'HTTP_X_CLIENT_IP' => $headers['HTTP_X_CLIENT_IP'],
            'HTTP_X_CONTENT_SHA256' => $headers['HTTP_X_CONTENT_SHA256'],
            'HTTP_X_SIGNATURE' => $headers['HTTP_X_SIGNATURE'],
        ]);

        // Simulasi request 2 bersamaan masuk dengan nonce sama
        $request2 = Request::create('/api/proxy/v1/berita', 'GET', [], [], [], [
            'HTTP_X_KEY_ID' => $headers['HTTP_X_KEY_ID'],
            'HTTP_X_TIMESTAMP' => $headers['HTTP_X_TIMESTAMP'],
            'HTTP_X_NONCE' => $nonce,
            'HTTP_X_CLIENT_IP' => $headers['HTTP_X_CLIENT_IP'],
            'HTTP_X_CONTENT_SHA256' => $headers['HTTP_X_CONTENT_SHA256'],
            'HTTP_X_SIGNATURE' => $headers['HTTP_X_SIGNATURE'],
        ]);

        $res1 = ProxySignatureV2::verify($request1, [$this->testKeyId => $this->testSecretKey], $now);
        $res2 = ProxySignatureV2::verify($request2, [$this->testKeyId => $this->testSecretKey], $now);

        // Hanya 1 yang lolos atomisitas, permintaan kedua ditolak NONCE_REPLAY_DETECTED
        $this->assertTrue($res1['valid'], 'Permintaan pertama harus lolos verifikasi atomik');
        $this->assertFalse($res2['valid'], 'Permintaan kedua dengan nonce identik wajib ditolak');
        $this->assertSame('NONCE_REPLAY_DETECTED', $res2['reason']);
    }

    /**
     * 19. Bukti Verifikasi Hash Multipart dengan Canonical Multipart Digest:
     * - Request valid lolos
     * - Field diubah ditolak 401 (BODY_HASH_MISMATCH)
     * - File diganti ditolak 401 (BODY_HASH_MISMATCH)
     * - Field ditambah ditolak 401 (BODY_HASH_MISMATCH)
     * - File dihapus ditolak 401 (BODY_HASH_MISMATCH)
     * - Downgrade body mode ditolak (INVALID_BODY_MODE)
     */
    public function test_multipart_canonical_digest_verification_and_strict_tamper_rejection(): void
    {
        // 1. Request Multipart Valid Lolos
        $tmpFile = tempnam(sys_get_temp_dir(), 'test_doc_');
        $originalFileContent = 'Konten berkas lampiran asli surat warga Cibatu 12345';
        file_put_contents($tmpFile, $originalFileContent);
        $uploaded = new UploadedFile($tmpFile, 'surat.pdf', 'application/pdf', null, true);

        $fields = [
            'nik' => '3201010101900001',
            'keperluan' => 'Pengajuan Surat Keterangan Usaha',
            'tanggal_lahir' => '1990-01-01',
        ];
        $fileDescriptors = [
            [
                'field' => 'file_lampiran',
                'index' => 0,
                'size' => strlen($originalFileContent),
                'sha256' => hash('sha256', $originalFileContent),
            ],
        ];

        $digest = ProxySignatureV2::buildMultipartDigest($fields, $fileDescriptors);
        $headers = $this->generateHeaders(
            'POST',
            '/api/proxy/v1/surat-pengajuan',
            [],
            '',
            time(),
            bin2hex(random_bytes(12)),
            '203.0.113.50',
            $this->testKeyId,
            $this->testSecretKey,
            'multipart',
            $digest
        );
        $headers['CONTENT_TYPE'] = 'multipart/form-data; boundary=---TestBoundary123';

        $reqValid = Request::create(
            '/api/proxy/v1/surat-pengajuan',
            'POST',
            $fields,
            [],
            ['file_lampiran' => $uploaded],
            $headers
        );

        $verifyValid = ProxySignatureV2::verify($reqValid, [$this->testKeyId => $this->testSecretKey]);
        $this->assertTrue($verifyValid['valid'], 'Request multipart valid dengan canonical digest wajib lolos verifikasi');

        // Helper untuk membuat request multipart dengan nonce segar
        $makeHeaders = function (string $digestMode = 'multipart', ?string $hash = null) use ($digest) {
            $h = $this->generateHeaders(
                'POST',
                '/api/proxy/v1/surat-pengajuan',
                [],
                '',
                time(),
                bin2hex(random_bytes(12)),
                '203.0.113.50',
                $this->testKeyId,
                $this->testSecretKey,
                $digestMode,
                $hash ?? $digest
            );
            $h['CONTENT_TYPE'] = 'multipart/form-data; boundary=---TestBoundary123';

            return $h;
        };

        // 2. Satu field diubah -> Wajib Ditolak BODY_HASH_MISMATCH
        $tamperedFields = $fields;
        $tamperedFields['keperluan'] = 'Pengajuan Palsu / Dimanipulasi';
        $reqTamperedField = Request::create(
            '/api/proxy/v1/surat-pengajuan',
            'POST',
            $tamperedFields,
            [],
            ['file_lampiran' => $uploaded],
            $makeHeaders()
        );
        $verifyTamperedField = ProxySignatureV2::verify($reqTamperedField, [$this->testKeyId => $this->testSecretKey]);
        $this->assertFalse($verifyTamperedField['valid'], 'Manipulasi nilai field non-file wajib ditolak');
        $this->assertSame('BODY_HASH_MISMATCH', $verifyTamperedField['reason']);

        // 3. File diganti (konten berbeda) -> Wajib Ditolak BODY_HASH_MISMATCH
        $tmpReplaced = tempnam(sys_get_temp_dir(), 'test_rep_');
        file_put_contents($tmpReplaced, 'Konten palsu hasil injeksi penyerang');
        $replacedUpload = new UploadedFile($tmpReplaced, 'surat.pdf', 'application/pdf', null, true);

        $reqReplacedFile = Request::create(
            '/api/proxy/v1/surat-pengajuan',
            'POST',
            $fields,
            [],
            ['file_lampiran' => $replacedUpload],
            $makeHeaders()
        );
        $verifyReplacedFile = ProxySignatureV2::verify($reqReplacedFile, [$this->testKeyId => $this->testSecretKey]);
        $this->assertFalse($verifyReplacedFile['valid'], 'Penggantian berkas file dengan hash berbeda wajib ditolak');
        $this->assertSame('BODY_HASH_MISMATCH', $verifyReplacedFile['reason']);

        // 4. Field ditambah -> Wajib Ditolak BODY_HASH_MISMATCH
        $addedFields = $fields;
        $addedFields['extra_injected_param'] = 'malicious';
        $reqAddedField = Request::create(
            '/api/proxy/v1/surat-pengajuan',
            'POST',
            $addedFields,
            [],
            ['file_lampiran' => $uploaded],
            $makeHeaders()
        );
        $verifyAddedField = ProxySignatureV2::verify($reqAddedField, [$this->testKeyId => $this->testSecretKey]);
        $this->assertFalse($verifyAddedField['valid'], 'Penambahan parameter baru pada form multipart wajib ditolak');
        $this->assertSame('BODY_HASH_MISMATCH', $verifyAddedField['reason']);

        // 5. File dihapus -> Wajib Ditolak BODY_HASH_MISMATCH
        $reqDeletedFile = Request::create(
            '/api/proxy/v1/surat-pengajuan',
            'POST',
            $fields,
            [],
            [],
            $makeHeaders()
        );
        $verifyDeletedFile = ProxySignatureV2::verify($reqDeletedFile, [$this->testKeyId => $this->testSecretKey]);
        $this->assertFalse($verifyDeletedFile['valid'], 'Penghapusan file lampiran wajib ditolak');
        $this->assertSame('BODY_HASH_MISMATCH', $verifyDeletedFile['reason']);

        // 6. Downgrade attack: Content-Type multipart tapi X-Body-Mode: raw -> Wajib Ditolak INVALID_BODY_MODE
        $downgradeHeaders = $makeHeaders('raw', hash('sha256', ''));
        $reqDowngrade = Request::create(
            '/api/proxy/v1/surat-pengajuan',
            'POST',
            $fields,
            [],
            ['file_lampiran' => $uploaded],
            $downgradeHeaders
        );
        $verifyDowngrade = ProxySignatureV2::verify($reqDowngrade, [$this->testKeyId => $this->testSecretKey]);
        $this->assertFalse($verifyDowngrade['valid'], 'Downgrade attack dengan X-Body-Mode: raw pada payload multipart wajib ditolak');
        $this->assertSame('INVALID_BODY_MODE', $verifyDowngrade['reason']);
    }

    /**
     * 21. Penolakan nama field multipart yang memuat titik, spasi, kolon, newline, atau karakter kontrol
     */
    public function test_multipart_rejects_malicious_field_names(): void
    {
        $maliciousNames = [
            'field:colon',
            "field\nnewline",
            "field\rcarriage_return",
            'field with space',
            'field.with.dot',
            "field\x00null_byte",
            'nested[foo][bar]',
        ];

        foreach ($maliciousNames as $badName) {
            $headers = $this->generateHeaders('POST', '/api/proxy/v1/pengaduan/submit', [], '', null, null, '203.0.113.50', null, null, 'multipart');
            $headers['CONTENT_TYPE'] = 'multipart/form-data';

            $req = Request::create(
                '/api/proxy/v1/pengaduan/submit',
                'POST',
                [$badName => 'some_value'],
                [],
                [],
                $headers
            );

            $result = ProxySignatureV2::verify($req, [$this->testKeyId => $this->testSecretKey]);
            $this->assertFalse($result['valid'], "Field name '{$badName}' seharusnya ditolak");
            $this->assertSame('INVALID_FIELD_NAME', $result['reason']);
        }
    }

    /**
     * 22. Resistansi terhadap tabrakan digest (collision resistance): dua body berbeda tidak pernah menghasilkan digest sama
     */
    public function test_multipart_collision_resistance_two_different_bodies(): void
    {
        $digestA = ProxySignatureV2::buildMultipartDigest(
            ['tag' => ['a', 'b'], 'title' => 'test'],
            [['field' => 'foto', 'index' => 0, 'size' => 10, 'sha256' => hash('sha256', '1')]]
        );

        // Body B: Urutan elemen array dibalik
        $digestB = ProxySignatureV2::buildMultipartDigest(
            ['tag' => ['b', 'a'], 'title' => 'test'],
            [['field' => 'foto', 'index' => 0, 'size' => 10, 'sha256' => hash('sha256', '1')]]
        );

        // Body C: Ukuran file berbeda
        $digestC = ProxySignatureV2::buildMultipartDigest(
            ['tag' => ['a', 'b'], 'title' => 'test'],
            [['field' => 'foto', 'index' => 0, 'size' => 11, 'sha256' => hash('sha256', '1')]]
        );

        // Body D: Nilai string berbeda
        $digestD = ProxySignatureV2::buildMultipartDigest(
            ['tag' => ['a', 'b'], 'title' => 'test2'],
            [['field' => 'foto', 'index' => 0, 'size' => 10, 'sha256' => hash('sha256', '1')]]
        );

        $this->assertNotEquals($digestA, $digestB, 'Urutan array berbeda harus menghasilkan digest berbeda');
        $this->assertNotEquals($digestA, $digestC, 'Ukuran file berbeda harus menghasilkan digest berbeda');
        $this->assertNotEquals($digestA, $digestD, 'Nilai scalar berbeda harus menghasilkan digest berbeda');
    }

    /**
     * 23. Bukti nama file asli dan Content-Type dari klien tidak dipercaya dan tidak mengubah digest
     */
    public function test_multipart_untrusted_client_filename_and_content_type(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'test_content_');
        file_put_contents($tmpFile, 'Sama persis 100% isi konten file.');
        $fileHash = hash_file('sha256', $tmpFile);
        $fileSize = filesize($tmpFile);

        // Upload A: nama file aman 'foto.jpg', MIME 'image/jpeg'
        $uploadA = new UploadedFile($tmpFile, 'foto.jpg', 'image/jpeg', null, true);
        // Upload B: nama file berbahaya '../../../etc/passwd.php', MIME 'application/x-php'
        $uploadB = new UploadedFile($tmpFile, '../../../etc/passwd.php', 'application/x-php', null, true);

        $reqA = Request::create('/test', 'POST', ['judul' => 'Uji'], [], ['foto' => $uploadA]);
        $reqB = Request::create('/test', 'POST', ['judul' => 'Uji'], [], ['foto' => $uploadB]);

        [$fieldsA, $filesA] = ProxySignatureV2::extractMultipartFromRequest($reqA);
        [$fieldsB, $filesB] = ProxySignatureV2::extractMultipartFromRequest($reqB);

        $digestA = ProxySignatureV2::buildMultipartDigest($fieldsA, $filesA);
        $digestB = ProxySignatureV2::buildMultipartDigest($fieldsB, $filesB);

        // Digest HARUS identik karena hanya mengikat nama field, indeks, ukuran, dan hash isi konten
        $this->assertSame($digestA, $digestB, 'Nama file dan Content-Type dari klien tidak boleh mempengaruhi digest');
        $this->assertSame('foto', $filesA[0]['field']);
        $this->assertSame(0, $filesA[0]['index']);
        $this->assertSame($fileSize, $filesA[0]['size']);
        $this->assertSame($fileHash, $filesA[0]['sha256']);
    }

    /**
     * 24. Mendukung beberapa file pada field yang sama (foto[] sampai 5 file) dan field array non-file
     */
    public function test_multipart_supports_multiple_files_on_same_field_and_array_fields(): void
    {
        $tmp1 = tempnam(sys_get_temp_dir(), 'photo1_');
        $tmp2 = tempnam(sys_get_temp_dir(), 'photo2_');
        $tmp3 = tempnam(sys_get_temp_dir(), 'photo3_');
        file_put_contents($tmp1, 'photo_content_1');
        file_put_contents($tmp2, 'photo_content_2');
        file_put_contents($tmp3, 'photo_content_3');

        $f1 = new UploadedFile($tmp1, 'p1.png', 'image/png', null, true);
        $f2 = new UploadedFile($tmp2, 'p2.png', 'image/png', null, true);
        $f3 = new UploadedFile($tmp3, 'p3.png', 'image/png', null, true);

        $fields = [
            'judul' => 'Laporan Kerusakan Fasilitas',
            'kategori' => ['infrastruktur', 'fasilitas-umum'],
            'lokasi' => 'Dusun Cibatu RT 01 RW 02',
        ];

        // Format foto[] dalam request
        $req = Request::create('/test', 'POST', $fields, [], ['foto' => [$f1, $f2, $f3]]);
        [$extractedFields, $extractedFiles] = ProxySignatureV2::extractMultipartFromRequest($req);

        $this->assertCount(3, $extractedFiles);
        $this->assertSame(0, $extractedFiles[0]['index']);
        $this->assertSame(1, $extractedFiles[1]['index']);
        $this->assertSame(2, $extractedFiles[2]['index']);
        $this->assertSame('foto', $extractedFiles[0]['field']);

        $digest = ProxySignatureV2::buildMultipartDigest($extractedFields, $extractedFiles);
        $this->assertNotEmpty($digest);
        $this->assertSame(64, strlen($digest));
    }

    /**
     * 25. Rate limit personal data menggunakan HMAC-SHA256 (bukan raw NIK atau sha256 polos)
     */
    public function test_rate_limit_nik_uses_hmac_sha256_and_does_not_contain_raw_nik_or_plain_sha256(): void
    {
        $dummyNik = '3201010101900001';
        $plainSha256 = hash('sha256', $dummyNik);
        $secret = 'mock-test-nik-secret-key-32chars';
        Config::set('proxy.rate_limit_nik_secret', $secret);

        $expectedHmac = hash_hmac('sha256', $dummyNik, $secret);

        $headers = $this->generateHeaders(
            'POST',
            '/api/proxy/v1/search-penduduk',
            [],
            json_encode(['nik' => $dummyNik, 'tanggal_lahir' => '1990-01-01', 'recaptcha_token' => 'mock-token'])
        );

        $response = $this->postJson('/api/proxy/v1/search-penduduk', [
            'nik' => $dummyNik,
            'tanggal_lahir' => '1990-01-01',
            'recaptcha_token' => 'mock-token',
        ], $headers);

        // Verifikasi bahwa rate limit key dibentuk menggunakan HMAC
        $expectedFailedKey = 'personal_data_nik_failed:'.$expectedHmac;
        $expectedSuccessKey = 'personal_data_nik_success:'.$expectedHmac;

        // Ambil limiter attempts
        $attemptsFailed = RateLimiter::attempts($expectedFailedKey);
        $attemptsSuccess = RateLimiter::attempts($expectedSuccessKey);
        $totalAttemptsOnHmac = $attemptsFailed + $attemptsSuccess;

        $this->assertGreaterThan(0, $totalAttemptsOnHmac, 'Rate limiter harus merekam hit pada kunci HMAC-SHA256');

        // Pastikan tidak ada hit pada plain SHA-256
        $plainFailedKey = 'personal_data_nik_failed:'.$plainSha256;
        $plainSuccessKey = 'personal_data_nik_success:'.$plainSha256;
        $this->assertSame(0, RateLimiter::attempts($plainFailedKey), 'Kunci cache tidak boleh memakai plain SHA-256');
        $this->assertSame(0, RateLimiter::attempts($plainSuccessKey), 'Kunci cache tidak boleh memakai plain SHA-256');

        // Pastikan tidak ada hit pada raw NIK
        $rawFailedKey = 'personal_data_nik_failed:'.$dummyNik;
        $rawSuccessKey = 'personal_data_nik_success:'.$dummyNik;
        $this->assertSame(0, RateLimiter::attempts($rawFailedKey), 'Kunci cache tidak boleh memuat NIK mentah');
        $this->assertSame(0, RateLimiter::attempts($rawSuccessKey), 'Kunci cache tidak boleh memuat NIK mentah');
    }

    public function test_rate_limit_nik_fails_with_runtime_exception_when_keys_missing_or_too_short(): void
    {
        $dummyNik = '3201010101900002';
        $middleware = new RateLimitPersonalDataMiddleware;
        $dummyRequest = Request::create('/api/v1/search-penduduk', 'POST', ['nik' => $dummyNik]);

        // Kasus A: proxy.rate_limit_nik_secret dan app.key keduanya kosong
        Config::set('proxy.rate_limit_nik_secret', null);
        Config::set('app.key', null);

        try {
            $middleware->handle($dummyRequest, fn () => response()->json(['ok' => true]));
            $this->fail('Harus gagal dengan RuntimeException ketika app.key dan secret kosong');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('kurang dari 32 karakter', $e->getMessage());
        }

        // Kasus B: proxy.rate_limit_nik_secret diisi tapi kurang dari 32 karakter (< 32 bytes)
        Config::set('proxy.rate_limit_nik_secret', 'short-secret');
        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));

        try {
            $middleware->handle($dummyRequest, fn () => response()->json(['ok' => true]));
            $this->fail('Harus gagal dengan RuntimeException ketika secret kustom < 32 karakter');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('PROXY_RATE_LIMIT_NIK_SECRET', $e->getMessage());
        }

        // Kasus C: Pengujian via HTTP Pipeline menghasilkan HTTP 500 generik saat secret lemah
        $headers = $this->generateHeaders(
            'POST',
            '/api/proxy/v1/search-penduduk',
            [],
            json_encode(['nik' => $dummyNik, 'tanggal_lahir' => '1990-01-01', 'recaptcha_token' => 'mock-token'])
        );

        $response = $this->postJson('/api/proxy/v1/search-penduduk', [
            'nik' => $dummyNik,
            'tanggal_lahir' => '1990-01-01',
            'recaptcha_token' => 'mock-token',
        ], $headers);
        $response->assertStatus(500);
    }
}
