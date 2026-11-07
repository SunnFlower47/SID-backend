<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class CleanupTempStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:cleanup-temp-storage';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Bersihkan file temporary (surat, qr_code) yang umurnya lebih dari 24 jam';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $directories = [
            Storage::disk('local')->path('generated_surat'),
            Storage::disk('local')->path('qr_codes'),
            Storage::disk('local')->path('surat-pdf'),
        ];

        $deletedCount = 0;

        foreach ($directories as $dir) {
            if (File::exists($dir)) {
                $files = File::files($dir);
                foreach ($files as $file) {
                    // Cek jika file lebih tua dari 24 jam
                    if (Carbon::createFromTimestamp($file->getMTime())->lessThan(Carbon::now()->subHours(24))) {
                        File::delete($file->getPathname());
                        $deletedCount++;
                    }
                }
            }
        }

        $this->info("Berhasil membersihkan {$deletedCount} file temporary yang sudah kedaluwarsa.");
    }
}
