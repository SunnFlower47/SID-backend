<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ApiProxyController extends Controller
{
    /**
     * Allowlist resmi rute proxy yang selaras dengan 20 kelompok endpoint frontend warga.
     * Format: [HTTP_METHOD, REGEX_PATTERN]
     */
    private const ALLOWED_ROUTES = [
        // Berita
        ['GET', '#^/berita$#'],
        ['GET', '#^/berita/[a-zA-Z0-9_-]+$#'],
        ['GET', '#^/berita-latest$#'],
        ['GET', '#^/berita-eksternal$#'],
        ['GET', '#^/berita-categories$#'],

        // Profil & Informasi Desa
        ['GET', '#^/desa-info$#'],
        ['GET', '#^/public-statistics/info-desa$#'],
        ['GET', '#^/kontak-desa$#'],
        ['GET', '#^/contact/info$#'],
        ['POST', '#^/contact/submit$#'],
        ['GET', '#^/statistics$#'],
        ['GET', '#^/struktur-desa$#'],
        ['GET', '#^/perangkat-desa$#'],
        ['GET', '#^/fasilitas-desa$#'],
        ['GET', '#^/umkm$#'],
        ['GET', '#^/geojson$#'],

        // Transparansi Keuangan & Pembangunan
        ['GET', '#^/apbdes$#'],
        ['GET', '#^/proyek-pembangunan$#'],
        ['GET', '#^/bantuan-sosial-transparansi$#'],

        // Layanan Warga: Bantuan Sosial
        ['POST', '#^/bantuan-sosial/check$#'],

        // Layanan Warga: Surat
        ['GET', '#^/surat-types$#'],
        ['GET', '#^/master-wilayah$#'],
        ['POST', '#^/search-penduduk$#'],
        ['POST', '#^/surat-pengajuan$#'],
        ['POST', '#^/surat-status$#'], // Dimigrasikan ke POST + CAPTCHA
        ['POST', '#^/surat-history$#'],

        // Layanan Warga: Pengaduan
        ['POST', '#^/pengaduan/submit$#'],

        // Testimoni & AI Chat
        ['GET', '#^/testimoni$#'],
        ['POST', '#^/testimoni$#'],
        ['POST', '#^/chat$#'],
    ];

    /**
     * Handle incoming proxy requests
     */
    public function proxy(Request $request, $path = '')
    {
        $method = strtoupper($request->method());
        $uri = $request->getRequestUri();

        // 1. Ekstraksi Path Internal (setelah /proxy/v1/)
        $pattern = '#/proxy/v1/?#';
        $fullPath = '/';
        if (preg_match($pattern, $uri, $matches, PREG_OFFSET_CAPTURE)) {
            $pos = $matches[0][1] + strlen($matches[0][0]);
            $remaining = substr($uri, $pos);
            $pathParts = explode('?', $remaining);
            $fullPath = '/'.ltrim($pathParts[0], '/');
        }

        // 2. Sanitasi & Deteksi Path Traversal
        $decodedPath = rawurldecode($fullPath);
        if (
            str_contains($decodedPath, '..') ||
            str_contains($decodedPath, '//') ||
            str_contains($decodedPath, '\\') ||
            str_contains($fullPath, '%2e%2e') ||
            str_contains($fullPath, '%00')
        ) {
            Log::warning('[ApiProxyController] Path traversal detected', [
                'method' => $method,
                'ip' => $request->attributes->get('proxy_client_ip', $request->ip()),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Path tidak valid.',
            ], 400);
        }

        // 3. Validasi Allowlist Eksplisit (Path + Method)
        $isAllowed = false;
        foreach (self::ALLOWED_ROUTES as [$allowedMethod, $regex]) {
            if ($method === $allowedMethod && preg_match($regex, $fullPath)) {
                $isAllowed = true;
                break;
            }
        }

        if (! $isAllowed) {
            Log::warning('[ApiProxyController] Route not in allowlist', [
                'method' => $method,
                'path' => $fullPath,
                'ip' => $request->attributes->get('proxy_client_ip', $request->ip()),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Endpoint tidak ditemukan dalam daftar proxy yang diizinkan.',
            ], 404);
        }

        try {
            $queryString = $request->getQueryString();
            $baseUrl = config('app.url', 'http://127.0.0.1:8000');
            $internalUrl = rtrim($baseUrl, '/').'/api/v1'.$fullPath.($queryString ? "?{$queryString}" : '');

            // Teruskan IP klien yang sudah terverifikasi signature-nya
            $clientIp = $request->attributes->get('proxy_client_ip', $request->ip());

            $headers = [
                'Accept' => 'application/json',
                'Content-Type' => $request->header('Content-Type', 'application/json'),
                'X-Forwarded-For' => $clientIp,
                'User-Agent' => $request->header('User-Agent', 'Cibatu-Next-Proxy/2.0'),
            ];

            // Teruskan token keamanan jika ada
            if ($request->header('X-Recaptcha-V3-Token')) {
                $headers['X-Recaptcha-V3-Token'] = $request->header('X-Recaptcha-V3-Token');
            }
            if ($request->header('X-Recaptcha-Token')) {
                $headers['X-Recaptcha-Token'] = $request->header('X-Recaptcha-Token');
            }
            if ($request->header('X-CSRF-Token')) {
                $headers['X-CSRF-Token'] = $request->header('X-CSRF-Token');
            }

            // Ekstrak data parameter atau JSON body
            $parsedData = $request->all();
            if (empty($parsedData) && ! empty($request->getContent())) {
                $decoded = json_decode($request->getContent(), true);
                if (is_array($decoded)) {
                    $parsedData = $decoded;
                }
            }

            $serverVars = array_merge($request->server->all(), [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => $request->header('Content-Type', 'application/json'),
                'HTTP_CONTENT_TYPE' => $request->header('Content-Type', 'application/json'),
                'REMOTE_ADDR' => $clientIp,
                'HTTP_X_FORWARDED_FOR' => $clientIp,
            ]);

            $rawContent = $request->getContent();

            // Eksekusi sub-request secara internal di dalam proses PHP
            $internalRequest = Request::create(
                $internalUrl,
                $method,
                $parsedData,
                $request->cookies->all(),
                $request->allFiles(),
                $serverVars,
                $rawContent
            );

            // Set client IP dan headers pada subrequest
            $internalRequest->server->set('REMOTE_ADDR', $clientIp);
            $internalRequest->attributes->set('proxy_client_ip', $clientIp);
            $internalRequest->attributes->set('proxy_signature_verified', true);

            foreach ($headers as $key => $value) {
                $internalRequest->headers->set($key, $value);
            }

            $response = app()->handle($internalRequest);

            // Log Error: DILARANG mencatat URL dengan query string (mencegah kebocoran PII/NIK)
            if ($response->getStatusCode() >= 400) {
                Log::error('Proxy Request Failed', [
                    'method' => $method,
                    'path' => $fullPath,
                    'status' => $response->getStatusCode(),
                ]);
            }

            return $response;

        } catch (\Exception $e) {
            Log::error('Proxy Internal Error', [
                'method' => $method,
                'path' => $fullPath,
                'msg' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada layanan internal desa.',
            ], 500);
        }
    }

    /**
     * Handle CORS preflight options request
     */
    public function options(Request $request)
    {
        return response('', 200)
            ->withHeaders([
                'Access-Control-Allow-Origin' => $request->header('Origin', '*'),
                'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type, Accept, Origin, User-Agent, X-Key-Id, X-Timestamp, X-Nonce, X-Client-Ip, X-Content-Sha256, X-Signature, X-Recaptcha-V3-Token, X-Recaptcha-Token, X-CSRF-Token',
                'Access-Control-Max-Age' => '86400',
            ]);
    }
}
