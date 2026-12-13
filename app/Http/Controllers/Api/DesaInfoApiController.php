<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DesaSetting;
use App\Traits\ApiResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DesaInfoApiController extends Controller
{
    use ApiResponse;

    /**
     * Get desa information
     */
    public function getDesaInfo()
    {
        return Cache::remember('api_desa_info_new', 15, function () {
            try {
                $desaInfo = DesaSetting::getDesaInfo();
                $kepalaDesa = DesaSetting::getKepalaDesaInfo();
                $sekretaris = DesaSetting::getSekretarisInfo();
                $logos = DesaSetting::getLogos();

                return response()->json([
                    'success' => true,
                    'data' => [
                        'desa' => $desaInfo,
                        'kepala_desa' => $kepalaDesa,
                        'sekretaris' => $sekretaris,
                        'logos' => $logos,
                        'nama_desa' => $desaInfo['nama_desa'] ?? 'Desa Cibatu',
                        'kecamatan' => $desaInfo['kecamatan'] ?? 'Cibatu',
                        'kabupaten' => $desaInfo['kabupaten'] ?? 'Purwakarta',
                        'provinsi' => $desaInfo['provinsi'] ?? 'Jawa Barat',
                        'alamat' => $desaInfo['alamat_lengkap'] ?? 'Jl. Cibatu Km. 15, Desa Cibatu',
                        'kode_pos' => $desaInfo['kode_pos'] ?? '41151',
                        'telepon' => $desaInfo['telepon'] ?? '(0264) 123456',
                        'email' => $desaInfo['email'] ?? 'desa@cibatu.id',
                        'website' => $desaInfo['website'] ?? 'https://cibatu.desa.id',
                    ],
                ])->withHeaders([
                    'Cache-Control' => 'public, max-age=7200',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            } catch (\Exception $e) {
                return $this->errorResponse('Gagal mengambil informasi desa', $e->getMessage(), 500);
            }
        });
    }

    /**
     * Get public desa info (nama desa + sosial media)
     */
    public function getPublicDesaInfo()
    {
        return Cache::remember('api_public_desa_info', 15, function () {
            try {
                $desaInfo = DesaSetting::getDesaInfo();

                $sanitizeUrl = function ($url) {
                    if (empty($url)) {
                        return null;
                    }
                    $parsed = parse_url($url);
                    if (! isset($parsed['scheme']) || ! in_array($parsed['scheme'], ['http', 'https'])) {
                        return null;
                    }

                    return filter_var($url, FILTER_SANITIZE_URL);
                };

                return response()->json([
                    'success' => true,
                    'data' => [
                        'nama_desa' => $desaInfo['nama_desa'] ?? 'Desa Cibatu',
                        'kecamatan' => $desaInfo['kecamatan'] ?? null,
                        'kabupaten' => $desaInfo['kabupaten'] ?? null,
                        'provinsi' => $desaInfo['provinsi'] ?? null,
                        'kode_pos' => $desaInfo['kode_pos'] ?? null,
                        'email' => $desaInfo['email'] ?? null,
                        'telepon' => $desaInfo['telepon'] ?? null,
                        'alamat' => $desaInfo['alamat_lengkap'] ?? null,
                        'logo_desa' => DesaSetting::getValue('logo_desa', null),
                        'visi' => DesaSetting::getValue('visi', null),
                        'misi' => DesaSetting::getValue('misi', null),
                        'sejarah' => DesaSetting::getValue('sejarah_desa', null),
                        'tahun_berdiri' => DesaSetting::getValue('tahun_berdiri', '1860'),
                        'kepala_desa_pertama' => DesaSetting::getValue('kepala_desa_pertama', 'Ki Arpan'),
                        'karakteristik_desa' => DesaSetting::getValue('karakteristik_desa', 'Industri'),
                        'latitude' => $desaInfo['latitude'] ?? null,
                        'longitude' => $desaInfo['longitude'] ?? null,
                        'ai_greeting' => DesaSetting::getValue('ai_greeting', 'Halo Warga! Ada yang bisa saya bantu?'),
                        'warna_primer' => DesaSetting::getValue('warna_primer', '#10b981'),
                        'nama_kepala_desa' => DesaSetting::getKepalaDesaInfo()['nama'] ?? 'Bapak Kades',
                        'meta_description' => DesaSetting::getValue('meta_description', 'Portal layanan mandiri...'),
                        'meta_keywords' => DesaSetting::getValue('meta_keywords', 'desa digital, purwakarta'),
                        'jam_operasional' => DesaSetting::getValue('jam_operasional', 'Senin - Jumat: 08:00 - 15:00'),
                        'social' => [
                            'facebook' => $sanitizeUrl(DesaSetting::getValue('link_facebook', '')),
                            'instagram' => $sanitizeUrl(DesaSetting::getValue('link_instagram', '')),
                            'whatsapp' => $sanitizeUrl(DesaSetting::getValue('link_whatsapp', '')),
                            'youtube' => $sanitizeUrl(DesaSetting::getValue('link_youtube', '')),
                            'tiktok' => $sanitizeUrl(DesaSetting::getValue('link_tiktok', '')),
                        ],
                    ],
                ])->withHeaders([
                    'Cache-Control' => 'public, max-age=600',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            } catch (\Exception $e) {
                return $this->errorResponse('Gagal mengambil info desa', null, 500);
            }
        });
    }

    /**
     * Get contact information
     */
    public function getContactInfo()
    {
        try {
            $desaInfo = DesaSetting::getDesaInfo();

            return $this->successResponse([
                'alamat' => $desaInfo['alamat_lengkap'] ?? '',
                'telepon' => $desaInfo['telepon'] ?? '',
                'email' => $desaInfo['email'] ?? '',
                'website' => $desaInfo['website'] ?? '',
                'kode_pos' => $desaInfo['kode_pos'] ?? '',
                'kecamatan' => $desaInfo['kecamatan'] ?? '',
                'kabupaten' => $desaInfo['kabupaten'] ?? '',
                'provinsi' => $desaInfo['provinsi'] ?? '',
            ]);
        } catch (\Exception $e) {
            return $this->errorResponse('Gagal mengambil informasi kontak', $e->getMessage(), 500);
        }
    }

    /**
     * Get GeoJSON batas wilayah desa
     * File disimpan di storage/app/public/geojson/ atau di S3/R2 dan dibaca server-side
     */
    public function getGeoJson()
    {
        try {
            $cached = Cache::get('api_geojson_batas_wilayah');
            if (is_array($cached)) {
                return response()->json([
                    'success' => true,
                    'data' => $cached,
                ])->withHeaders([
                    'Cache-Control' => 'public, max-age=3600',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }

            $storedUrl = DesaSetting::getValue('batas_wilayah_geojson', null);

            if (! is_string($storedUrl) || trim($storedUrl) === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'GeoJSON batas wilayah belum diupload.',
                ], 404);
            }

            $cleanPath = $this->resolveValidatedGeoJsonPath($storedUrl);
            if ($cleanPath === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Path GeoJSON tidak valid atau ditolak.',
                ], 404);
            }

            $geojsonContent = $this->readGeoJsonFromAllowedDisk($cleanPath);

            if (! is_string($geojsonContent) || $geojsonContent === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'File GeoJSON tidak ditemukan di server penyimpanan.',
                ], 404);
            }

            if (strlen($geojsonContent) > 10 * 1024 * 1024) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ukuran file GeoJSON melebihi batas maksimal.',
                ], 422);
            }

            $geojson = json_decode($geojsonContent, true);

            if (
                json_last_error() !== JSON_ERROR_NONE
                || ! is_array($geojson)
                || ! isset($geojson['type'])
                || ! in_array($geojson['type'], ['FeatureCollection', 'Feature', 'Polygon', 'MultiPolygon', 'GeometryCollection'], true)
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'File GeoJSON tidak valid.',
                ], 422);
            }

            Cache::put('api_geojson_batas_wilayah', $geojson, 3600);

            return response()->json([
                'success' => true,
                'data' => $geojson,
            ])->withHeaders([
                'Cache-Control' => 'public, max-age=3600',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\Exception $e) {
            return $this->errorResponse('Gagal mengambil GeoJSON', 'Terjadi kesalahan saat membaca berkas GeoJSON.', 500);
        }
    }

    /**
     * Resolve dan validasi path GeoJSON dari pengaturan tanpa melakukan request HTTP eksternal.
     */
    private function resolveValidatedGeoJsonPath(string $storedValue): ?string
    {
        $decodedOnce = rawurldecode($storedValue);
        $decodedTwice = rawurldecode($decodedOnce);

        foreach ([$storedValue, $decodedOnce, $decodedTwice] as $candidate) {
            if (
                str_contains($candidate, "\0")
                || str_contains($candidate, '\\')
                || str_contains($candidate, '..')
            ) {
                return null;
            }
        }

        $parsed = parse_url(trim($storedValue));
        if (! is_array($parsed) || empty($parsed['path'])) {
            return null;
        }

        if (isset($parsed['scheme']) && ! in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) {
            return null;
        }

        if (! empty($parsed['host'])) {
            if (! $this->isConfiguredStorageAuthority($parsed)) {
                return null;
            }
        }

        $cleanPath = ltrim((string) $parsed['path'], '/');

        $bucket = (string) config('filesystems.disks.s3.bucket', '');
        if ($bucket !== '' && (str_starts_with($cleanPath, $bucket.'/') || $cleanPath === $bucket)) {
            $cleanPath = substr($cleanPath, strlen($bucket.'/'));
        }

        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, strlen('storage/'));
        }

        if (! preg_match('#^geojson/[a-zA-Z0-9_\-/]+\.(?:geo)?json$#', $cleanPath)) {
            return null;
        }

        return $cleanPath;
    }

    /**
     * Pastikan host URL berasal dari host penyimpanan milik aplikasi (menolak IP privat/metadata/SSRF).
     */
    private function isConfiguredStorageAuthority(array $parsedUrl): bool
    {
        $host = strtolower((string) ($parsedUrl['host'] ?? ''));
        $scheme = strtolower((string) ($parsedUrl['scheme'] ?? 'https'));
        $port = (int) ($parsedUrl['port'] ?? ($scheme === 'https' ? 443 : 80));

        if ($host === '') {
            return false;
        }

        $allowedBases = array_filter([
            config('app.url'),
            config('filesystems.disks.public.url'),
            config('filesystems.disks.s3.url'),
            config('filesystems.disks.s3.endpoint'),
        ], fn ($u) => is_string($u) && $u !== '');

        $matchesConfigured = false;
        foreach ($allowedBases as $base) {
            $baseParts = parse_url($base);
            if (! is_array($baseParts) || empty($baseParts['host'])) {
                continue;
            }

            $baseHost = strtolower($baseParts['host']);
            $baseScheme = strtolower((string) ($baseParts['scheme'] ?? 'https'));
            $basePort = (int) ($baseParts['port'] ?? ($baseScheme === 'https' ? 443 : 80));

            if ($host === $baseHost && $port === $basePort) {
                $matchesConfigured = true;
                break;
            }
        }

        if (! $matchesConfigured) {
            return false;
        }

        // Blokir IP literal loopback/privat/link-local/metadata kecuali host storage lokal eksplisit di non-produksi
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $isPublicIp = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
            if (! $isPublicIp && ! app()->environment(['local', 'testing'])) {
                return false;
            }

            // Tetap blokir alamat cloud metadata dan host tanpa port S3 lokal yang dikonfigurasi
            if (Str::startsWith($host, '169.254.')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Baca konten GeoJSON hanya dari disk penyimpanan aplikasi (dengan verifikasi realpath untuk disk lokal).
     */
    private function readGeoJsonFromAllowedDisk(string $cleanPath): ?string
    {
        $defaultDisk = (string) config('filesystems.default', 'public');
        $disks = array_values(array_unique([$defaultDisk, 'public', 's3']));

        foreach ($disks as $diskName) {
            if (! config("filesystems.disks.{$diskName}")) {
                continue;
            }

            $driver = config("filesystems.disks.{$diskName}.driver");
            $disk = Storage::disk($diskName);

            if ($driver === 'local') {
                $root = realpath($disk->path(''));
                $target = realpath($disk->path($cleanPath));

                if ($root === false || $target === false) {
                    continue;
                }

                if (! str_starts_with($target, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                    continue;
                }
            }

            if ($disk->exists($cleanPath)) {
                return $disk->get($cleanPath);
            }
        }

        return null;
    }
}
