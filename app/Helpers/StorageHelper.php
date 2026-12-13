<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Storage;

class StorageHelper
{
    /**
     * Get file URL yang kompatibel dengan shared hosting
     */
    public static function getFileUrl($path, $disk = null)
    {
        // Gunakan Storage::url() agar otomatis menggunakan disk default (SeaweedFS/R2/S3)
        return Storage::url($path);
    }

    /**
     * Cek apakah file ada di storage
     */
    public static function fileExists($path, $disk = 'local')
    {
        // Coba dengan Storage facade dulu
        if (Storage::disk($disk)->exists($path)) {
            return true;
        }

        // Fallback: cek dengan disk path
        try {
            $fullPath = Storage::disk($disk)->path($path);

            return file_exists($fullPath);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Hapus file secara aman dari disk default atau fallback disk (public, s3, local)
     */
    public static function deleteFile($path)
    {
        if (! $path) {
            return false;
        }

        $defaultDisk = config('filesystems.default', 'public');
        try {
            if (Storage::disk($defaultDisk)->exists($path)) {
                return Storage::disk($defaultDisk)->delete($path);
            }
        } catch (\Throwable $e) {
        }

        foreach (['public', 's3', 'local'] as $disk) {
            if ($disk === $defaultDisk) {
                continue;
            }
            try {
                if ($disk === 's3' && ! config('filesystems.disks.s3.key')) {
                    continue;
                }
                if (Storage::disk($disk)->exists($path)) {
                    return Storage::disk($disk)->delete($path);
                }
            } catch (\Throwable $e) {
            }
        }

        return false;
    }

    /**
     * Cek status storage link
     */
    public static function isStorageLinked()
    {
        return is_link(public_path('storage'));
    }

    /**
     * Buat storage link jika belum ada (untuk VPS)
     */
    public static function createStorageLink()
    {
        if (! self::isStorageLinked()) {
            try {
                \Artisan::call('storage:link');

                return true;
            } catch (\Exception $e) {
                return false;
            }
        }

        return true;
    }
}
