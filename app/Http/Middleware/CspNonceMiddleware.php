<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class CspNonceMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $nonce);
        view()->share('csp_nonce', $nonce);

        if (class_exists(Vite::class)) {
            Vite::useCspNonce($nonce);
        }

        $response = $next($request);

        $cspHeader = $this->buildCspHeader($nonce);
        $response->headers->set('Content-Security-Policy', $cspHeader);

        return $response;
    }

    /**
     * Build CSP header dengan nonce
     */
    private function buildCspHeader(string $nonce): string
    {
        $isDev = app()->environment(['local', 'testing']);

        // Whitelist host lokal (Vite HMR & SeaweedFS) dan inline/eval dev hanya untuk non-produksi
        $localStorageHosts = $isDev ? ' http://localhost:8333 http://127.0.0.1:8333' : '';
        $viteHosts = $isDev
            ? ' http://localhost:5173 http://127.0.0.1:5173 ws://localhost:5173 ws://127.0.0.1:5173 http://localhost:5174 http://127.0.0.1:5174 ws://localhost:5174 ws://127.0.0.1:5174 http://localhost:5175 http://127.0.0.1:5175 ws://localhost:5175 ws://127.0.0.1:5175'
            : '';
        $devScriptExtras = $isDev ? " 'unsafe-inline' 'unsafe-eval'{$viteHosts}" : '';
        $scriptSrcAttr = $isDev ? "script-src-attr 'unsafe-inline'" : "script-src-attr 'none'";

        $mediaStorageHosts = ' https://pub-0a581c22a5f04777b366071e7b30d2ed.r2.dev https://api-vilage.sunnflower.site';

        return implode('; ', [
            "default-src 'self' https://www.google.com https://www.gstatic.com https://www.recaptcha.net",
            "script-src 'self' 'nonce-{$nonce}'{$devScriptExtras} https://www.google.com https://www.gstatic.com https://www.recaptcha.net https://static.cloudflareinsights.com",
            $scriptSrcAttr,
            "style-src 'self' 'unsafe-inline'{$viteHosts} https://fonts.googleapis.com https://fonts.bunny.net https://cdnjs.cloudflare.com",
            "font-src 'self' data: https://fonts.gstatic.com https://fonts.bunny.net https://cdnjs.cloudflare.com",
            "img-src 'self' data: blob: https:{$viteHosts}{$localStorageHosts}{$mediaStorageHosts}",
            "connect-src 'self'{$viteHosts}{$localStorageHosts}{$mediaStorageHosts} https://admin-dscibatu.pemdescibatu2001.online https://pemdescibatu2001.online https://www.google.com https://www.gstatic.com https://www.recaptcha.net",
            "frame-src 'self' https://www.google.com https://www.gstatic.com https://www.recaptcha.net https://recaptcha.net",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "media-src 'self' data:",
        ]);
    }
}
