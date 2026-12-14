<?php

namespace Tests\Feature;

use App\Jobs\SyncPbbMapagbumiJob;
use App\Models\DesaSetting;
use App\Models\PajakPbbObjek;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SsrfAndTlsHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_geojson_rejects_ssrf_and_path_traversal_urls_without_outbound_http(): void
    {
        Storage::fake('public');
        Http::fake();

        $maliciousValues = [
            'http://127.0.0.1/geojson/batas.geojson',
            'http://127.0.0.1:8080/secret.json',
            'http://169.254.169.254/latest/meta-data/iam/security-credentials/',
            'http://169.254.169.254/geojson/meta.geojson',
            'http://10.0.0.5/geojson/internal.geojson',
            'https://evil.example/geojson/outside.geojson',
            'file:///etc/passwd',
            'file:///geojson/local.geojson',
            '../../.env',
            'geojson/../../.env',
            'geojson/%2e%2e/%2e%2e/.env',
        ];

        foreach ($maliciousValues as $value) {
            Cache::forget('api_geojson_batas_wilayah');
            DesaSetting::setValue('batas_wilayah_geojson', $value);

            $response = $this->getJson('/api/v1/geojson');

            $response->assertStatus(404)
                ->assertJson(['success' => false]);
        }

        Http::assertNothingSent();
    }

    public function test_get_geojson_serves_validated_geojson_from_public_disk_only(): void
    {
        Config::set('filesystems.default', 'public');
        Storage::fake('public');
        Http::fake();

        $sampleGeoJson = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['nama' => 'Desa Cibatu'],
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[107.4, -6.5], [107.41, -6.5], [107.41, -6.51], [107.4, -6.5]]],
                    ],
                ],
            ],
        ]);

        Storage::disk('public')->put('geojson/batas-test.geojson', $sampleGeoJson);
        DesaSetting::setValue('batas_wilayah_geojson', '/storage/geojson/batas-test.geojson');
        Cache::forget('api_geojson_batas_wilayah');

        $response = $this->getJson('/api/v1/geojson');

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'type' => 'FeatureCollection',
                ],
            ]);

        Http::assertNothingSent();
    }

    public function test_get_geojson_rejects_invalid_json_structure(): void
    {
        Config::set('filesystems.default', 'public');
        Storage::fake('public');

        Storage::disk('public')->put('geojson/invalid.geojson', json_encode(['hello' => 'world']));
        DesaSetting::setValue('batas_wilayah_geojson', '/storage/geojson/invalid.geojson');
        Cache::forget('api_geojson_batas_wilayah');

        $this->getJson('/api/v1/geojson')
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_sync_pbb_job_forces_tls_verification_outside_local_and_supports_ca_bundle(): void
    {
        $objek = PajakPbbObjek::create(['nop' => '3214.010.001.001-0001.0']);

        // Meskipun PBB_SYNC_VERIFY_TLS=false, lingkungan produksi/testing tetap memaksa verify=true
        Config::set('services.mapagbumi.verify_tls', false);
        Config::set('services.mapagbumi.ca_bundle', null);

        $job = new SyncPbbMapagbumiJob($objek, 0);
        $this->assertTrue($job->resolveTlsVerifyOption());

        $this->app->detectEnvironment(fn () => 'production');
        $this->assertTrue($job->resolveTlsVerifyOption());

        // Jika CA bundle valid dikonfigurasi, path bundle dikembalikan
        $tempCa = tempnam(sys_get_temp_dir(), 'ca_bundle_');
        Config::set('services.mapagbumi.ca_bundle', $tempCa);
        $this->assertSame($tempCa, $job->resolveTlsVerifyOption());
        @unlink($tempCa);

        // Hanya di local dan tanpa CA bundle opsi verify_tls=false diizinkan
        Config::set('services.mapagbumi.ca_bundle', null);
        $this->app->detectEnvironment(fn () => 'local');
        $this->assertFalse($job->resolveTlsVerifyOption());
    }

    public function test_sync_pbb_job_sanitizes_nop_and_redacts_errors_in_logs(): void
    {
        Log::spy();
        Config::set('services.mapagbumi.url', 'https://mapagbumi.purwakartakab.go.id');
        Config::set('services.mapagbumi.verify_tls', true);

        Http::fake([
            'https://mapagbumi.purwakartakab.go.id/nop*' => Http::response('Server Error', 500),
        ]);

        $objek = PajakPbbObjek::create(['nop' => '3214.010.001.001-0001.0']);
        $job = new SyncPbbMapagbumiJob($objek, 0);
        $job->handle();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'nop=321401000100100010');
        });

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($objek) {
            return ! str_contains($message, '321401000100100010')
                && ($context['pbb_objek_id'] ?? null) === $objek->id
                && ($context['status'] ?? null) === 500;
        })->once();
    }
}
