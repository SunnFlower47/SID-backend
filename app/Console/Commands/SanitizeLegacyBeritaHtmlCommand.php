<?php

namespace App\Console\Commands;

use App\Models\Berita;
use App\Services\Security\HtmlSanitizerService;
use Illuminate\Console\Command;

class SanitizeLegacyBeritaHtmlCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'berita:sanitize-html
                            {--apply : Terapkan hasil sanitasi ke database (default adalah --dry-run)}';

    /**
     * The console command description.
     */
    protected $description = 'Sanitasi konten HTML dan ringkasan berita lama secara idempotent (default dry-run).';

    public function handle(HtmlSanitizerService $sanitizer): int
    {
        $apply = (bool) $this->option('apply');
        $total = 0;
        $changed = 0;

        Berita::query()->orderBy('id')->chunkById(100, function ($items) use ($sanitizer, $apply, &$total, &$changed) {
            foreach ($items as $berita) {
                $total++;

                $origKonten = (string) ($berita->konten ?? '');
                $cleanKonten = $sanitizer->sanitizeBeritaHtml($origKonten);

                $origExcerpt = $berita->getRawOriginal('excerpt');
                $cleanExcerpt = $origExcerpt !== null
                    ? $sanitizer->sanitizePlainText((string) $origExcerpt)
                    : null;

                $dirty = ($cleanKonten !== $origKonten) || ($cleanExcerpt !== $origExcerpt);

                if ($dirty) {
                    $changed++;
                    if ($apply) {
                        $berita->konten = $cleanKonten;
                        $berita->excerpt = $cleanExcerpt;
                        $berita->saveQuietly();
                    }
                }
            }
        });

        $mode = $apply ? 'APPLY' : 'DRY-RUN';
        $this->info("[{$mode}] Total berita diperiksa: {$total} | Baris berubah: {$changed}");

        return self::SUCCESS;
    }
}
