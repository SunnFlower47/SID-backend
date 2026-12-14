<?php

namespace App\Services\Auth;

use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ResilientNotPwnedVerifier implements UncompromisedVerifier
{
    public function __construct(
        protected ?int $timeout = null
    ) {}

    public function verify($data): bool
    {
        $value = (string) ($data['value'] ?? '');
        $threshold = (int) ($data['threshold'] ?? 0);

        if ($value === '') {
            return false;
        }

        $hash = strtoupper(sha1($value));
        $prefix = substr($hash, 0, 5);
        $timeout = $this->timeout ?? (int) config('auth.password_policy.uncompromised_timeout', 3);

        try {
            $response = Http::withHeaders(['Add-Padding' => 'true'])
                ->timeout($timeout)
                ->get('https://api.pwnedpasswords.com/range/'.$prefix);
        } catch (Throwable) {
            Log::warning('Pemeriksaan kata sandi bocor (HIBP) dilewati karena layanan tidak terjangkau.');

            return true;
        }

        if (! $response->successful()) {
            Log::warning('Pemeriksaan kata sandi bocor (HIBP) dilewati karena respons layanan gagal.', [
                'status' => $response->status(),
            ]);

            return true;
        }

        foreach (preg_split('/\r?\n/', trim($response->body())) as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }

            [$suffix, $count] = explode(':', $line, 2);

            if ($prefix.$suffix === $hash && (int) trim($count) > $threshold) {
                return false;
            }
        }

        return true;
    }
}
