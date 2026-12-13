<?php

namespace App\Jobs;

use App\Models\PajakPbbObjek;
use App\Models\PajakPbbTagihan;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncPbbMapagbumiJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $pbbObjek;

    protected $delaySeconds;

    /**
     * Create a new job instance.
     */
    public function __construct(PajakPbbObjek $pbbObjek, $delaySeconds = 5)
    {
        $this->pbbObjek = $pbbObjek;
        $this->delaySeconds = $delaySeconds;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $nop = preg_replace('/\D/', '', (string) ($this->pbbObjek->nop ?? ''));

            if ($nop === '') {
                Log::warning('PBB sync dilewati karena NOP kosong.', [
                    'pbb_objek_id' => $this->pbbObjek->id,
                ]);

                return;
            }

            $baseUrl = rtrim((string) config('services.mapagbumi.url', 'https://mapagbumi.purwakartakab.go.id'), '/');
            $verifyOption = $this->resolveTlsVerifyOption();

            $response = Http::timeout(30)
                ->withOptions(['verify' => $verifyOption])
                ->get($baseUrl.'/nop', ['nop' => $nop]);

            if ($response->successful()) {
                $html = $response->body();

                // Extract data-page attribute
                if (preg_match('/<div[^>]*id="app"[^>]*data-page="([^"]+)"/', $html, $matches)) {
                    $jsonStr = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
                    $data = json_decode($jsonStr, true);

                    if (isset($data['props'])) {
                        $props = $data['props'];

                        // Extract uncensored name from dataSppt if available
                        $uncensoredName = null;
                        if (! empty($props['dataSppt']) && isset($props['dataSppt'][0]['nm_wp_sppt'])) {
                            $uncensoredName = $props['dataSppt'][0]['nm_wp_sppt'];
                        }

                        // Update Objek
                        $updateData = [
                            'alamat_wp' => $props['alamat_wp'] ?? null,
                            'alamat_objek' => $props['alamat_op'] ?? null,
                            'luas_bumi' => $props['luas_bumi'] ?? null,
                            'luas_bangunan' => $props['luas_bng'] ?? null,
                            'last_synced_at' => now(),
                        ];

                        if ($uncensoredName) {
                            $updateData['nama_wp'] = $uncensoredName;
                        } elseif (empty($this->pbbObjek->nama_wp)) {
                            // Hanya gunakan nama bersensor jika DB masih kosong
                            $updateData['nama_wp'] = $props['nm_wp'] ?? null;
                        }

                        $this->pbbObjek->update($updateData);

                        // Delete old tagihan to replace with new ones
                        $this->pbbObjek->tagihans()->delete();

                        // Insert new tagihan
                        if (! empty($props['dataSppt'])) {
                            $tagihans = [];
                            foreach ($props['dataSppt'] as $sppt) {
                                $tagihans[] = [
                                    'pajak_pbb_objek_id' => $this->pbbObjek->id,
                                    'tahun' => $sppt['thn_pajak_sppt'],
                                    'pbb_terhutang' => $sppt['pbb_yg_harus_dibayar_sppt'] ?? 0,
                                    'jatuh_tempo' => $sppt['tgl_jatuh_tempo_sppt'] ?? null,
                                    'status' => $sppt['status'] ?? 'BELUM LUNAS',
                                    'tanggal_bayar' => $sppt['tgl_pembayaran_sppt'] ?? null,
                                    'denda' => $sppt['denda'] ?? 0,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ];
                            }

                            // Batch insert
                            PajakPbbTagihan::insert($tagihans);
                        }
                    }
                }
            } else {
                Log::warning('Gagal fetch data PBB Mapagbumi.', [
                    'pbb_objek_id' => $this->pbbObjek->id,
                    'status' => $response->status(),
                ]);
            }
        } catch (\Exception $e) {
            $redactedMessage = preg_replace('/nop=[^&\s]+/i', 'nop=[REDACTED]', $e->getMessage());
            Log::error('Error saat sinkronisasi data PBB Mapagbumi.', [
                'pbb_objek_id' => $this->pbbObjek->id,
                'exception' => get_class($e),
                'message' => $redactedMessage,
            ]);
        }

        // Delay to prevent rate limiting
        if ($this->delaySeconds > 0) {
            sleep($this->delaySeconds);
        }
    }

    /**
     * Tentukan opsi verifikasi TLS Guzzle secara fail-safe.
     * Produksi selalu memaksa verify = true (atau CA bundle eksplisit bila dikonfigurasi).
     */
    public function resolveTlsVerifyOption(): bool|string
    {
        $caBundle = config('services.mapagbumi.ca_bundle');
        if (is_string($caBundle) && trim($caBundle) !== '' && is_file($caBundle)) {
            return $caBundle;
        }

        if (app()->environment('local') && config('services.mapagbumi.verify_tls') === false) {
            return false;
        }

        return true;
    }
}
