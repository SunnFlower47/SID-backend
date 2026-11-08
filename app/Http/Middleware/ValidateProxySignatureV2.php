<?php

namespace App\Http\Middleware;

use App\Services\Security\ProxySignatureV2;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateProxySignatureV2
{
    /**
     * Handle an incoming request.
     * Memverifikasi tanda tangan HMAC-SHA256 V2 dari Next.js Proxy.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Jika request internal telah diverifikasi upstream oleh ApiProxyController
        if ($request->attributes->get('proxy_signature_verified') === true) {
            return $next($request);
        }

        $verification = ProxySignatureV2::verify($request);

        if (! $verification['valid']) {
            // Spesifikasi: Semua penolakan mengembalikan 401 generik tanpa detail teknis
            return response()->json([
                'message' => 'Unauthorized',
            ], 401);
        }

        $clientIp = $verification['client_ip'];

        // Tandai request sebagai valid dari proxy terpercaya dan simpan IP klien asli
        $request->attributes->set('proxy_signature_verified', true);
        $request->attributes->set('proxy_client_ip', $clientIp);
        $request->attributes->set('proxy_key_id', $verification['key_id']);

        // Set IP klien resmi untuk rate limiting dan audit logging setelah signature terbukti valid
        $request->server->set('REMOTE_ADDR', $clientIp);

        return $next($request);
    }
}
