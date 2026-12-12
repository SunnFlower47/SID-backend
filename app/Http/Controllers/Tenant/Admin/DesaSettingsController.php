<?php

namespace App\Http\Controllers\Tenant\Admin;

use App\Http\Controllers\Controller;
use App\Models\DesaSetting;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DesaSettingsController extends Controller
{
    private const ALLOWED_GEOJSON_TYPES = [
        'FeatureCollection',
        'Feature',
        'Polygon',
        'MultiPolygon',
        'GeometryCollection',
    ];

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Resolve explicit public disk for public village assets (logos, geojson).
     */
    private function publicDisk(): string
    {
        $default = (string) config('filesystems.default', 'public');

        return in_array($default, ['s3', 'public'], true) ? $default : 'public';
    }

    /**
     * Display settings page (admin or web-desa)
     */
    public function index()
    {
        Gate::authorize('settings.view');

        return redirect()->route('settings.index');
    }

    /**
     * Update settings
     */
    public function update(Request $request)
    {
        Gate::authorize('settings.edit');

        $validated = $request->validate([
            'settings' => 'required|array',
            'settings.*.key' => 'required|string|max:120',
            'settings.*.value' => 'nullable|string',
            'settings.*.type' => 'required|string|in:text,image,json',
            'settings.*.group' => 'required|string|max:80',
        ]);

        foreach ($validated['settings'] as $setting) {
            $value = $setting['value'] ?? null;

            // Handle image and json (GeoJSON) file upload with strict content-based validation
            if (in_array($setting['type'], ['image', 'json'], true) && $request->hasFile("files.{$setting['key']}")) {
                $file = $request->file("files.{$setting['key']}");
                $newUrl = $this->validateAndStoreSettingFile($file, $setting['type'], "files.{$setting['key']}");

                // Delete old file after validating and storing new file
                $existingSetting = DesaSetting::where('key', $setting['key'])->first();
                if ($existingSetting) {
                    $this->deleteOldFile($existingSetting->value);
                }

                $value = $newUrl;

                if ($setting['type'] === 'json') {
                    Cache::forget('api_geojson_batas_wilayah');
                }
            }

            DesaSetting::setValue(
                $setting['key'],
                $value,
                $setting['type'],
                $setting['group']
            );
        }

        return Redirect::back()
            ->with('success', 'Pengaturan desa berhasil diperbarui.');
    }

    /**
     * Update specific setting
     */
    public function updateSetting(Request $request, $key)
    {
        Gate::authorize('settings.edit');

        $setting = DesaSetting::where('key', $key)->firstOrFail();

        $validated = $request->validate([
            'value' => 'nullable|string',
            'type' => 'sometimes|string|in:text,image,json',
            'group' => 'sometimes|string|max:80',
            'description' => 'nullable|string|max:500',
        ]);

        // Handle image and json (GeoJSON) file upload with strict content-based validation
        if (in_array($setting->type, ['image', 'json'], true) && $request->hasFile('file')) {
            $file = $request->file('file');
            $newUrl = $this->validateAndStoreSettingFile($file, $setting->type, 'file');

            $this->deleteOldFile($setting->value);
            $validated['value'] = $newUrl;

            if ($setting->type === 'json') {
                Cache::forget('api_geojson_batas_wilayah');
            }
        }

        $setting->update($validated);

        return Response::json([
            'success' => true,
            'message' => 'Pengaturan berhasil diperbarui.',
            'setting' => $setting,
        ]);
    }

    /**
     * Export settings
     */
    public function export()
    {
        Gate::authorize('settings.export');

        $settings = DesaSetting::all();

        $data = $settings->map(function ($setting) {
            return [
                'key' => $setting->key,
                'value' => $setting->value,
                'type' => $setting->type,
                'group' => $setting->group,
                'description' => $setting->description,
            ];
        });

        $filename = 'desa_settings_'.date('Y-m-d_H-i-s').'.json';

        return Response::json($data)
            ->header('Content-Disposition', "attachment; filename={$filename}");
    }

    /**
     * Import settings
     */
    public function import(Request $request)
    {
        Gate::authorize('settings.import');

        $request->validate([
            'file' => 'required|file|mimes:json|max:1024',
        ]);

        $file = $request->file('file');
        $content = file_get_contents($file->getPathname());
        $data = json_decode((string) $content, true);

        if (! is_array($data)) {
            return Redirect::back()
                ->with('error', 'File JSON tidak valid.');
        }

        foreach ($data as $setting) {
            if (! is_array($setting) || empty($setting['key']) || ! is_string($setting['key'])) {
                continue;
            }

            $key = $setting['key'];
            $value = isset($setting['value']) ? (string) $setting['value'] : null;

            // Prevent SSRF / path traversal via imported batas_wilayah_geojson
            if ($key === 'batas_wilayah_geojson' && $value !== null && $value !== '') {
                if (preg_match('#^https?://#i', $value) || str_contains($value, '..')) {
                    throw ValidationException::withMessages([
                        'file' => 'Nilai batas_wilayah_geojson pada berkas impor tidak diizinkan.',
                    ]);
                }
            }

            DesaSetting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'type' => in_array($setting['type'] ?? 'text', ['text', 'image', 'json', 'datetime', 'number'], true)
                        ? ($setting['type'] ?? 'text')
                        : 'text',
                    'group' => (string) ($setting['group'] ?? 'general'),
                    'description' => isset($setting['description']) ? (string) $setting['description'] : null,
                ]
            );
        }

        return Redirect::back()
            ->with('success', 'Pengaturan desa berhasil diimpor.');
    }

    /**
     * Validate uploaded setting file strictly by content/MIME and store with UUID name on explicit public disk.
     *
     * @throws ValidationException
     */
    private function validateAndStoreSettingFile(UploadedFile $file, string $type, string $fieldName): string
    {
        $rawHead = (string) @file_get_contents($file->getPathname(), false, null, 0, 4096);
        $originalExt = strtolower($file->getClientOriginalExtension());

        // Reject script/SVG payloads regardless of spoofed MIME or double extensions
        if (
            in_array($originalExt, ['php', 'phtml', 'phar', 'svg', 'svgz', 'html', 'htm', 'js'], true)
            || preg_match('/<\?(php|=)|\b<svg\b/i', $rawHead)
        ) {
            throw ValidationException::withMessages([
                $fieldName => 'Jenis berkas tidak diizinkan demi keamanan (SVG atau berkas skrip ditolak).',
            ]);
        }

        $disk = $this->publicDisk();

        if ($type === 'image') {
            $validator = Validator::make(
                [$fieldName => $file],
                [$fieldName => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp', 'max:2048']]
            );
            $validator->validate();

            if (@getimagesize($file->getPathname()) === false) {
                throw ValidationException::withMessages([
                    $fieldName => 'Berkas gambar tidak valid.',
                ]);
            }

            $safeExt = match ($file->extension()) {
                'png' => 'png',
                'webp' => 'webp',
                default => 'jpg',
            };

            $filename = (string) Str::uuid().'.'.$safeExt;
            $path = $file->storeAs('logos', $filename, $disk);

            return Storage::disk($disk)->url($path);
        }

        // GeoJSON validation
        $validator = Validator::make(
            [$fieldName => $file],
            [$fieldName => ['required', 'file', 'max:5120']]
        );
        $validator->validate();

        if (! in_array($originalExt, ['json', 'geojson'], true)) {
            throw ValidationException::withMessages([
                $fieldName => 'Berkas peta wajib berformat .json atau .geojson.',
            ]);
        }

        $decoded = json_decode((string) file_get_contents($file->getPathname()), true);
        if (
            ! is_array($decoded)
            || ! isset($decoded['type'])
            || ! in_array($decoded['type'], self::ALLOWED_GEOJSON_TYPES, true)
        ) {
            throw ValidationException::withMessages([
                $fieldName => 'Isi berkas bukan struktur GeoJSON yang valid.',
            ]);
        }

        $filename = (string) Str::uuid().'.geojson';
        $path = $file->storeAs('geojson', $filename, $disk);

        return Storage::disk($disk)->url($path);
    }

    /**
     * Delete old file from explicit public storage safely.
     */
    private function deleteOldFile($value): void
    {
        if (! $value) {
            return;
        }

        try {
            $path = parse_url($value, PHP_URL_PATH);
            if (! $path) {
                return;
            }

            $path = ltrim($path, '/');

            $bucket = (string) config('filesystems.disks.s3.bucket', '');
            if ($bucket !== '' && (str_starts_with($path, $bucket.'/') || $path === $bucket)) {
                $path = substr($path, strlen($bucket.'/'));
            }

            if (str_starts_with($path, 'storage/')) {
                $path = substr($path, strlen('storage/'));
            }

            $disk = $this->publicDisk();
            if ($path && Storage::disk($disk)->exists($path)) {
                Storage::disk($disk)->delete($path);
            }
        } catch (\Exception $e) {
            Log::warning('Failed to delete old setting file: '.$e->getMessage());
        }
    }
}
