<?php

namespace App\Services\Konten;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BeritaImageService
{
    public const MAX_BYTES = 2097152; // 2 MB

    private const ALLOWED_MIMES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /**
     * Resolve explicit public disk for inline berita images.
     */
    public function publicDisk(): string
    {
        $default = (string) config('filesystems.default', 'public');

        return in_array($default, ['s3', 'public'], true) ? $default : 'public';
    }

    /**
     * Validate and store an uploaded inline berita image on explicit public disk with UUID filename.
     *
     * @throws ValidationException
     */
    public function storeUploadedImage(UploadedFile $file, string $fieldName = 'image'): string
    {
        $rawHead = (string) @file_get_contents($file->getPathname(), false, null, 0, 4096);
        $originalExt = strtolower($file->getClientOriginalExtension());

        if (
            in_array($originalExt, ['php', 'phtml', 'phar', 'svg', 'svgz', 'html', 'htm', 'js'], true)
            || preg_match('/<\?(php|=)|\b<svg\b/i', $rawHead)
        ) {
            throw ValidationException::withMessages([
                $fieldName => 'Jenis berkas tidak diizinkan demi keamanan (SVG atau skrip ditolak).',
            ]);
        }

        Validator::make(
            [$fieldName => $file],
            [$fieldName => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp', 'max:2048']]
        )->validate();

        $imageInfo = @getimagesize($file->getPathname());
        $detectedMime = is_array($imageInfo) ? ($imageInfo['mime'] ?? null) : null;

        if (! $detectedMime || ! isset(self::ALLOWED_MIMES[$detectedMime])) {
            throw ValidationException::withMessages([
                $fieldName => 'Berkas gambar tidak valid (hanya PNG, JPG, WebP yang diizinkan).',
            ]);
        }

        $safeExt = self::ALLOWED_MIMES[$detectedMime];
        $filename = (string) Str::uuid().'.'.$safeExt;
        $disk = $this->publicDisk();

        $path = $file->storeAs('berita/inline', $filename, $disk);
        if (! $path) {
            throw new \RuntimeException('Gagal menyimpan gambar berita ke storage publik.');
        }

        return $this->resolvePublicUrl($disk, $path);
    }

    /**
     * Decode and store a legacy base64 data URI image (png/jpg/webp <= 2MB) on explicit public disk.
     */
    public function storeBase64Image(string $dataUri): ?string
    {
        if (! preg_match('#^data:image/(png|jpeg|jpg|webp);base64,([A-Za-z0-9+/=\r\n]+)$#i', trim($dataUri), $matches)) {
            return null;
        }

        $binary = base64_decode(preg_replace('/\s+/', '', $matches[2]), true);
        if ($binary === false || $binary === '' || strlen($binary) > self::MAX_BYTES) {
            return null;
        }

        $imageInfo = @getimagesizefromstring($binary);
        $detectedMime = is_array($imageInfo) ? ($imageInfo['mime'] ?? null) : null;
        if (! $detectedMime || ! isset(self::ALLOWED_MIMES[$detectedMime])) {
            return null;
        }

        $safeExt = self::ALLOWED_MIMES[$detectedMime];
        $disk = $this->publicDisk();
        $path = 'berita/inline/'.Str::uuid().'.'.$safeExt;

        $stored = Storage::disk($disk)->put($path, $binary);
        if (! $stored) {
            return null;
        }

        return $this->resolvePublicUrl($disk, $path);
    }

    private function resolvePublicUrl(string $disk, string $path): string
    {
        if ($disk === 'public') {
            return '/storage/'.ltrim($path, '/');
        }

        return Storage::disk($disk)->url($path);
    }
}
