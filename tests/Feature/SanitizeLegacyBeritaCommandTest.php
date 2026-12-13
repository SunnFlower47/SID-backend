<?php

namespace Tests\Feature;

use App\Models\Berita;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SanitizeLegacyBeritaCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_berita_sanitize_html_command_is_dry_run_by_default_and_idempotent_on_apply(): void
    {
        $author = User::factory()->create();

        $unsafeBerita = Berita::create([
            'judul' => 'Berita Lama Unsafe',
            'slug' => 'berita-lama-unsafe',
            'konten' => '<p>Isi resmi</p><script>alert(1)</script><img src="https://cdn.example.com/a.jpg" onerror="alert(2)">',
            'excerpt' => '<svg onload=alert(1)></svg>Ringkasan lama',
            'kategori' => 'berita',
            'status' => 'published',
            'author_id' => $author->id,
        ]);

        $safeBerita = Berita::create([
            'judul' => 'Berita Lama Aman',
            'slug' => 'berita-lama-aman',
            'konten' => '<p>Sudah bersih</p>',
            'excerpt' => 'Ringkasan bersih',
            'kategori' => 'berita',
            'status' => 'published',
            'author_id' => $author->id,
        ]);

        // 1. Default dry-run does NOT mutate DB
        $exitDry = Artisan::call('berita:sanitize-html');
        $this->assertSame(0, $exitDry);
        $dryOutput = Artisan::output();
        $this->assertStringContainsString('[DRY-RUN] Total berita diperiksa: 2 | Baris berubah: 1', $dryOutput);
        $this->assertStringNotContainsString('<script>', $dryOutput);
        $this->assertStringContainsString('<script>alert(1)</script>', (string) $unsafeBerita->fresh()->konten);

        // 2. --apply mutates unsafe row, leaves safe row untouched
        $exitApply = Artisan::call('berita:sanitize-html', ['--apply' => true]);
        $this->assertSame(0, $exitApply);
        $applyOutput = Artisan::output();
        $this->assertStringContainsString('[APPLY] Total berita diperiksa: 2 | Baris berubah: 1', $applyOutput);

        $unsafeBerita->refresh();
        $safeBerita->refresh();
        $this->assertStringNotContainsString('<script', $unsafeBerita->konten);
        $this->assertStringNotContainsString('onerror', $unsafeBerita->konten);
        $this->assertSame('Ringkasan lama', $unsafeBerita->excerpt);
        $this->assertSame('<p>Sudah bersih</p>', $safeBerita->konten);

        // 3. Re-running --apply is idempotent (0 changes)
        $exitReapply = Artisan::call('berita:sanitize-html', ['--apply' => true]);
        $this->assertSame(0, $exitReapply);
        $this->assertStringContainsString('Baris berubah: 0', Artisan::output());
    }
}
