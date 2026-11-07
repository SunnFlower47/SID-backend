<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

class StorageDiskExplicitTest extends TestCase
{
    /**
     * Whitelist berkas/kelas yang diizinkan memanggil store() tanpa disk eksplisit
     * karena menggunakan default disk publik (misal wrapper FileUploadService).
     */
    protected array $allowedPublicFiles = [
        'app/Services/System/FileUploadService.php',
        // Modul publik yang memang diunggah ke disk default (s3 / public)
        'app/Http/Controllers/Tenant/Konten/BeritaController.php',
        'app/Http/Controllers/Tenant/Admin/DesaSettingsController.php',
        'app/Http/Controllers/Tenant/Admin/VillageProfileController.php',
        'app/Http/Controllers/Tenant/Pelayanan/StrukturDesaController.php',
        'app/Http/Controllers/Tenant/Pelayanan/FasilitasDesaController.php',
        'app/Http/Controllers/Tenant/Pelayanan/KontakDesaController.php',
        'app/Http/Controllers/Tenant/Pelayanan/UmkmController.php',
    ];

    /**
     * Folder/file yang dikecualikan (kode mati atau migrasi masa lalu).
     */
    protected array $ignoredDirectories = [
        'app/Http/Controllers/ApiAdminPanel',
    ];

    public function test_sensitive_storage_calls_must_specify_explicit_disk()
    {
        $appPath = app_path();
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($appPath));
        $violations = [];

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relativePath = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));

            // Lewati folder yang diabaikan (kode mati)
            foreach ($this->ignoredDirectories as $ignored) {
                if (str_starts_with($relativePath, $ignored)) {
                    continue 2;
                }
            }

            // Lewati whitelist publik resmi
            if (in_array($relativePath, $this->allowedPublicFiles)) {
                continue;
            }

            $content = file_get_contents($file->getPathname());
            $lines = explode("\n", $content);

            foreach ($lines as $index => $line) {
                $lineNum = $index + 1;
                $trimmed = trim($line);

                // Abaikan baris komentar
                if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
                    continue;
                }

                // Cek Storage::put tanpa disk eksplisit (misal bukan Storage::disk(...)->put)
                if (preg_match('/Storage::put\s*\(/', $line)) {
                    $violations[] = "{$relativePath}:{$lineNum} memanggil Storage::put() tanpa disk eksplisit.";
                }

                // Cek $file->store(...) tanpa parameter disk kedua
                // store('folder') -> 1 argumen, store('folder', 'disk') -> 2 argumen
                if (preg_match('/->store\s*\(\s*[\'"][^\'"]+[\'"]\s*\)/', $line)) {
                    $violations[] = "{$relativePath}:{$lineNum} memanggil ->store() tanpa parameter disk eksplisit.";
                }

                // Cek $file->storeAs(...) tanpa parameter disk ketiga
                // storeAs('folder', $name) -> 2 argumen, storeAs('folder', $name, 'disk') -> 3 argumen
                if (preg_match('/->storeAs\s*\(\s*[^,]+,\s*[^,\)]+\s*\)/', $line)) {
                    $violations[] = "{$relativePath}:{$lineNum} memanggil ->storeAs() tanpa parameter disk eksplisit.";
                }
            }
        }

        $this->assertEmpty(
            $violations,
            "Ditemukan pemanggilan penyimpanan berkas tanpa disk eksplisit:\n".implode("\n", $violations)
        );
    }
}
