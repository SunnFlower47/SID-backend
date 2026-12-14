<?php

namespace App\Console\Commands;

use App\Models\Berita;
use App\Services\Konten\BeritaImageService;
use App\Services\Security\HtmlSanitizerService;
use Illuminate\Console\Command;

class MigrateBeritaBase64ImagesCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'berita:migrate-base64-images
                            {--apply : Konversi gambar base64 ke storage publik dan perbarui DB (default dry-run)}';

    /**
     * The console command description.
     */
    protected $description = 'Konversi gambar data:image base64 di konten berita lama menjadi berkas di storage publik (default dry-run).';

    public function handle(BeritaImageService $imageService, HtmlSanitizerService $sanitizer): int
    {
        $apply = (bool) $this->option('apply');
        $totalRows = 0;
        $changedRows = 0;
        $convertedImages = 0;
        $rejectedImages = 0;

        Berita::query()->orderBy('id')->chunkById(50, function ($items) use (
            $imageService,
            $sanitizer,
            $apply,
            &$totalRows,
            &$changedRows,
            &$convertedImages,
            &$rejectedImages
        ) {
            foreach ($items as $berita) {
                $totalRows++;
                $konten = (string) ($berita->konten ?? '');

                if (! preg_match('/data:image\//i', $konten)) {
                    continue;
                }

                $rowModified = false;
                $updatedKonten = preg_replace_callback(
                    '#<img\b([^>]*?)\bsrc=(["\'])(data:image/[^"\']+)\2([^>]*)>#i',
                    function (array $matches) use ($imageService, $apply, &$rowModified, &$convertedImages, &$rejectedImages) {
                        $dataUri = $matches[3];

                        if (! preg_match('#^data:image/(png|jpeg|jpg|webp);base64,#i', $dataUri)) {
                            $rejectedImages++;

                            return '';
                        }

                        if (! $apply) {
                            $convertedImages++;
                            $rowModified = true;

                            return $matches[0];
                        }

                        $url = $imageService->storeBase64Image($dataUri);
                        if (! $url) {
                            $rejectedImages++;

                            return '';
                        }

                        $convertedImages++;
                        $rowModified = true;

                        return '<img'.$matches[1].'src="'.e($url).'"'.$matches[4].'>';
                    },
                    $konten
                );

                if ($rowModified) {
                    $changedRows++;
                    if ($apply && is_string($updatedKonten)) {
                        $berita->konten = $sanitizer->sanitizeBeritaHtml($updatedKonten);
                        $berita->saveQuietly();
                    }
                }
            }
        });

        $mode = $apply ? 'APPLY' : 'DRY-RUN';
        $this->info("[{$mode}] Total berita: {$totalRows} | Baris terdampak: {$changedRows} | Gambar dikonversi: {$convertedImages} | Ditolak: {$rejectedImages}");

        return self::SUCCESS;
    }
}
