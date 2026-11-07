<?php

namespace Tests\Unit;

use App\Services\System\FileUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class FileUploadServiceTest extends TestCase
{
    protected FileUploadService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new FileUploadService;
        Storage::fake('public');
    }

    public function test_upload_allows_whitelisted_public_folder()
    {
        $file = UploadedFile::fake()->image('banner.jpg');
        $stored = $this->service->upload($file, 'berita/photos', 'public');

        $this->assertNotFalse($stored);
        $this->assertStringStartsWith('berita/photos/', $stored);
        Storage::disk('public')->assertExists($stored);
    }

    public function test_upload_rejects_non_whitelisted_or_sensitive_folder()
    {
        $file = UploadedFile::fake()->create('dokumen.pdf', 100);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tidak termasuk dalam allowlist publik');

        $this->service->upload($file, 'pengaduan', 'public');
    }

    public function test_replace_rejects_sensitive_folder()
    {
        $file = UploadedFile::fake()->create('dokumen.pdf', 100);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tidak termasuk dalam allowlist publik');

        $this->service->replace($file, 'old.pdf', 'mutasi-documents', 'public');
    }
}
