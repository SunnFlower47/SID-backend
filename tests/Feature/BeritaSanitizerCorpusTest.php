<?php

namespace Tests\Feature;

use App\Models\Berita;
use App\Models\User;
use App\Services\Security\HtmlSanitizerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BeritaSanitizerCorpusTest extends TestCase
{
    use RefreshDatabase;

    public function test_html_sanitizer_neutralizes_entire_xss_test_corpus(): void
    {
        $corpusPath = base_path('docs/xss-test-corpus.json');
        $this->assertFileExists($corpusPath);

        $corpus = json_decode((string) file_get_contents($corpusPath), true);
        $this->assertIsArray($corpus);
        $this->assertNotEmpty($corpus['cases'] ?? []);

        /** @var HtmlSanitizerService $sanitizer */
        $sanitizer = app(HtmlSanitizerService::class);

        foreach ($corpus['cases'] as $case) {
            $output = $sanitizer->sanitizeBeritaHtml($case['input']);

            foreach ($case['forbidden'] ?? [] as $forbiddenToken) {
                $this->assertStringNotContainsStringIgnoringCase(
                    $forbiddenToken,
                    $output,
                    "XSS corpus case [{$case['id']}] retained forbidden token [{$forbiddenToken}] in output: {$output}"
                );
            }

            foreach ($case['must_contain'] ?? [] as $requiredToken) {
                $this->assertStringContainsString(
                    $requiredToken,
                    $output,
                    "XSS corpus case [{$case['id']}] stripped allowed token [{$requiredToken}] from output: {$output}"
                );
            }
        }
    }

    public function test_berita_store_and_update_persist_only_sanitized_html(): void
    {
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('Admin Desa');

        $payload = '<p>Pengumuman Resmi</p><script>alert(1)</script><img src="https://cdn.example.com/foto.jpg" onerror="alert(2)" alt="Foto"><img src="data:image/png;base64,AAAA"><a href="javascript:alert(3)">Jahat</a> <a href="https://example.id">Resmi</a>';

        $this->actingAs($admin)->post(route('berita.store'), [
            'judul' => 'Berita Uji Sanitasi',
            'konten' => $payload,
            'excerpt' => '<script>alert(9)</script>Ringkasan aman',
            'kategori' => 'berita',
            'status' => 'published',
        ])->assertRedirect(route('berita.index'));

        $berita = Berita::where('judul', 'Berita Uji Sanitasi')->firstOrFail();

        $this->assertStringContainsString('<p>Pengumuman Resmi</p>', $berita->konten);
        $this->assertStringContainsString('href="https://example.id"', $berita->konten);
        $this->assertStringContainsString('rel="noopener noreferrer"', $berita->konten);
        $this->assertStringContainsString('src="https://cdn.example.com/foto.jpg"', $berita->konten);
        $this->assertStringNotContainsString('<script', $berita->konten);
        $this->assertStringNotContainsString('onerror', $berita->konten);
        $this->assertStringNotContainsString('javascript:', $berita->konten);
        $this->assertStringNotContainsString('data:image/', $berita->konten);
        $this->assertSame('Ringkasan aman', $berita->excerpt);

        // Update also sanitizes
        $this->actingAs($admin)->put(route('berita.update', $berita->slug), [
            'judul' => 'Berita Uji Sanitasi',
            'konten' => '<svg onload="alert(99)"></svg><h2>Update</h2><p style="color:red">Isi</p>',
            'excerpt' => '<img src=x onerror=alert(1)>Teks ringkas',
            'kategori' => 'berita',
            'status' => 'published',
        ])->assertRedirect(route('berita.index'));

        $berita->refresh();
        $this->assertStringNotContainsString('<svg', $berita->konten);
        $this->assertStringNotContainsString('style=', $berita->konten);
        $this->assertStringContainsString('<h2>Update</h2>', $berita->konten);
        $this->assertSame('Teks ringkas', $berita->excerpt);
    }
}
