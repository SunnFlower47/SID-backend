<?php

namespace Tests\Feature;

use App\Models\Berita;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BeritaImageUploadAndMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_image_endpoint_permissions_validation_uuid_and_throttle(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'public']);

        $viewer = User::factory()->create(['email_verified_at' => now()]);
        $viewer->assignRole('Viewer');

        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('Admin Desa');

        $validPng = UploadedFile::fake()->image('kegiatan.png', 200, 200);

        // Viewer (without berita.create/edit) receives 403
        $this->actingAs($viewer)
            ->postJson(route('berita.upload-image'), ['image' => $validPng])
            ->assertStatus(403);

        // Dangerous uploads rejected: SVG, PHP polyglot, oversized (>2MB)
        $svg = UploadedFile::fake()->createWithContent('bad.svg', '<svg onload="alert(1)"></svg>');
        $this->actingAs($admin)
            ->postJson(route('berita.upload-image'), ['image' => $svg])
            ->assertStatus(422);

        $polyglot = UploadedFile::fake()->createWithContent('shell.png', "\x89PNG\r\n\x1a\n<?php echo 1; ?>");
        $this->actingAs($admin)
            ->postJson(route('berita.upload-image'), ['image' => $polyglot])
            ->assertStatus(422);

        $oversized = UploadedFile::fake()->image('huge.jpg')->size(2500);
        $this->actingAs($admin)
            ->postJson(route('berita.upload-image'), ['image' => $oversized])
            ->assertStatus(422);

        // Valid upload succeeds with UUID name & throttle header
        $res = $this->actingAs($admin)
            ->postJson(route('berita.upload-image'), ['image' => $validPng]);

        $res->assertStatus(200)
            ->assertHeader('X-RateLimit-Limit', '30')
            ->assertJson(['success' => true]);

        $url = (string) $res->json('url');
        $this->assertMatchesRegularExpression('#^/storage/berita/inline/[0-9a-f\-]{36}\.png$#i', $url);

        $relativePath = ltrim(str_replace('/storage/', '', $url), '/');
        Storage::disk('public')->assertExists($relativePath);
    }

    public function test_migrate_base64_images_command_converts_legacy_inline_images_safely(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'public']);

        $author = User::factory()->create();
        $pngFile = UploadedFile::fake()->image('dummy.png', 10, 10);
        $tinyPngBase64 = base64_encode((string) file_get_contents($pngFile->getPathname()));

        $berita = Berita::create([
            'judul' => 'Berita Dengan Base64',
            'slug' => 'berita-dengan-base64',
            'konten' => '<p>Foto:</p><img src="data:image/png;base64,'.$tinyPngBase64.'" alt="Legacy"><img src="data:image/svg+xml;base64,PHN2Zz4=">',
            'kategori' => 'berita',
            'status' => 'published',
            'author_id' => $author->id,
        ]);

        // Default dry-run does not modify DB
        Artisan::call('berita:migrate-base64-images');
        $dryOutput = Artisan::output();
        $this->assertStringContainsString('[DRY-RUN]', $dryOutput);
        $this->assertStringContainsString('Baris terdampak: 1', $dryOutput);
        $this->assertStringContainsString('data:image/png;base64,', (string) $berita->fresh()->konten);

        // Apply converts valid PNG base64 to UUID public file & strips SVG base64
        Artisan::call('berita:migrate-base64-images', ['--apply' => true]);
        $applyOutput = Artisan::output();
        $this->assertStringContainsString('[APPLY]', $applyOutput);
        $this->assertStringContainsString('Gambar dikonversi: 1', $applyOutput);

        $updatedKonten = (string) $berita->fresh()->konten;
        $this->assertStringNotContainsString('data:image/', $updatedKonten);
        $this->assertMatchesRegularExpression('#/storage/berita/inline/[0-9a-f\-]{36}\.png#i', $updatedKonten);

        // Idempotent second run
        Artisan::call('berita:migrate-base64-images', ['--apply' => true]);
        $this->assertStringContainsString('Baris terdampak: 0', Artisan::output());
    }
}
