<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminSecurityMiddleware
{
    /**
     * Handle an incoming request.
     * Menerapkan security headers standar untuk melindungi dari clickjacking, MIME-sniffing, dan XSS.
     *
     * Catatan Keamanan:
     * Pemeriksaan string naif (WAF regex sederhana) dinonaktifkan demi mencegah false positive
     * pada konten sah seperti editor berita (HTML), deskripsi APBDes, dan data formulir warga.
     * Perlindungan SQL Injection terjamin oleh Eloquent PDO Parameter Binding,
     * dan perlindungan XSS terjamin oleh React JSX escaping dan DOMPurify.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Security Headers standar industri
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}
