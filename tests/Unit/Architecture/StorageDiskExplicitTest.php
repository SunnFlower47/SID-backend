<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

class StorageDiskExplicitTest extends TestCase
{
    /**
     * Whitelist berkas publik spesifik yang diizinkan memanggil operasi storage publik (logo, berita publik, dsb.)
     */
    protected array $allowedPublicFiles = [
        'app/Http/Controllers/Tenant/Admin/DesaSettingsController.php',
        'app/Http/Controllers/Tenant/Admin/VillageProfileController.php',
        'app/Http/Controllers/Tenant/Pelayanan/KontakDesaController.php',
        'app/Services/System/FileUploadService.php',
        'app/Helpers/StorageHelper.php',
        'app/Models/Berita.php',
        'app/Models/StrukturDesa.php',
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

            $content = file_get_contents($file->getPathname());
            $lines = explode("\n", $content);

            $isWhitelistedPublicFile = in_array($relativePath, $this->allowedPublicFiles, true);

            foreach ($lines as $index => $line) {
                $lineNum = $index + 1;
                $trimmed = trim($line);

                // Abaikan baris komentar
                if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
                    continue;
                }

                // Cek storage_path('app/...') langsung di seluruh app/
                if (preg_match('#storage_path\s*\(\s*[\'"]app[/\'"]#i', $line)) {
                    $violations[] = "{$relativePath}:{$lineNum} memanggil storage_path('app/...') langsung alih-alih Storage::disk(...)->path(...).";
                }

                // Rule-rule berikut dicek untuk file di luar allowlist publik
                if (! $isWhitelistedPublicFile) {
                    // Cek Storage::put tanpa disk eksplisit
                    if (preg_match('/Storage::put\s*\(/', $line)) {
                        $violations[] = "{$relativePath}:{$lineNum} memanggil Storage::put() tanpa disk eksplisit.";
                    }

                    // Cek Storage::(get|exists|delete|url|download|response) tanpa disk eksplisit
                    if (preg_match('/Storage::(get|exists|delete|url|download|response)\s*\(/', $line)) {
                        $violations[] = "{$relativePath}:{$lineNum} memanggil Storage facade tanpa disk eksplisit.";
                    }

                    // Cek $file->store(...) tanpa parameter disk kedua
                    if (preg_match('/->store\s*\(\s*[\'"][^\'"]+[\'"]\s*\)/', $line)) {
                        $violations[] = "{$relativePath}:{$lineNum} memanggil ->store() tanpa parameter disk eksplisit.";
                    }

                    // Cek $file->storeAs(...) tanpa parameter disk ketiga
                    if (preg_match('/->storeAs\s*\(\s*[^,]+,\s*[^,\)]+\s*\)/', $line)) {
                        $violations[] = "{$relativePath}:{$lineNum} memanggil ->storeAs() tanpa parameter disk eksplisit.";
                    }

                    // Cek $file->putFile(...) tanpa parameter disk kedua
                    if (preg_match('/->putFile\s*\(\s*[\'"][^\'"]+[\'"]\s*,\s*[^,\)]+\s*\)/', $line)) {
                        $violations[] = "{$relativePath}:{$lineNum} memanggil ->putFile() tanpa disk eksplisit.";
                    }

                    // Cek $file->putFileAs(...) tanpa parameter disk ketiga
                    if (preg_match('/->putFileAs\s*\(\s*[^,]+,\s*[^,]+,\s*[^,\)]+\s*\)/', $line)) {
                        $violations[] = "{$relativePath}:{$lineNum} memanggil ->putFileAs() tanpa disk eksplisit.";
                    }
                }
            }
        }

        $this->assertEmpty(
            $violations,
            "Ditemukan pelanggaran penegakan penyimpanan berkas:\n".implode("\n", $violations)
        );
    }
}
