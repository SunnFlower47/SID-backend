<?php

namespace Tests\Feature\Storage;

use Aws\S3\S3Client;
use Tests\TestCase;

class SeaweedFsIntegrationTest extends TestCase
{
    protected ?S3Client $s3Client = null;

    protected string $bucket = 'desa-cibatu-public';

    protected string $endpoint = 'http://127.0.0.1:8333';

    protected function setUp(): void
    {
        parent::setUp();

        // Cek apakah SeaweedFS kontainer berjalan di port 8333
        $connection = @fsockopen('127.0.0.1', 8333, $errno, $errstr, 0.5);
        if (! is_resource($connection)) {
            $this->markTestSkipped('SeaweedFS container is not running on 127.0.0.1:8333 (offline/no Docker). Integration test skipped gracefully.');
        }
        fclose($connection);

        $this->s3Client = new S3Client([
            'version' => 'latest',
            'region' => 'us-east-1',
            'endpoint' => $this->endpoint,
            'use_path_style_endpoint' => true,
            'credentials' => [
                'key' => 'seaweed_dev_key',
                'secret' => 'seaweed_dev_secret_change_me',
            ],
        ]);

        try {
            if (! $this->s3Client->doesBucketExist($this->bucket)) {
                $this->markTestSkipped("SeaweedFS S3 is reachable, but bucket '{$this->bucket}' has not been initialized. Run scripts/init-seaweedfs.bat first.");
            }
        } catch (\Throwable $e) {
            $this->markTestSkipped("SeaweedFS S3 is not ready: {$e->getMessage()}");
        }
    }

    public function test_authenticated_laravel_can_write_and_read_public_file_in_seaweedfs()
    {
        $key = 'berita/test-seaweed-'.uniqid().'.txt';
        $content = 'Konten publik uji berita desa cibatu '.now();

        // 1. Write file
        $this->s3Client->putObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'Body' => $content,
            'ContentType' => 'text/plain',
        ]);

        // 2. Read back
        $result = $this->s3Client->getObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
        ]);

        $this->assertEquals($content, (string) $result['Body']);

        // 3. Clean up
        $this->s3Client->deleteObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
        ]);
    }

    public function test_anonymous_can_read_public_file_directly_via_http()
    {
        $key = 'galeri/test-public-anon-'.uniqid().'.txt';
        $content = 'Konten foto galeri desa untuk publik';

        $this->s3Client->putObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'Body' => $content,
            'ContentType' => 'text/plain',
        ]);

        $publicUrl = "{$this->endpoint}/{$this->bucket}/{$key}";
        $responseContent = @file_get_contents($publicUrl);

        $this->assertEquals($content, $responseContent);

        // Clean up
        $this->s3Client->deleteObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
        ]);
    }

    public function test_anonymous_cannot_write_to_seaweedfs()
    {
        $url = "{$this->endpoint}/{$this->bucket}/unauthorized.txt";

        $context = stream_context_create([
            'http' => [
                'method' => 'PUT',
                'content' => 'Malicious payload',
                'ignore_errors' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        // Status code header harus 403 Forbidden
        $responseHeaders = $http_response_header ?? [];
        $statusLine = $responseHeaders[0] ?? '';

        $this->assertStringContainsString('403', $statusLine);
    }
}
