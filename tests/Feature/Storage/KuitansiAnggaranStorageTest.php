<?php

namespace Tests\Feature\Storage;

use App\Models\Apbdes;
use App\Models\HistoriPengeluaran;
use App\Models\User;
use App\Services\Keuangan\AnggaranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class KuitansiAnggaranStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Permission::firstOrCreate(['name' => 'anggaran.view', 'guard_name' => 'web']);
    }

    public function test_authorized_user_can_download_bukti_pengeluaran_from_private_disk()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('anggaran.view');

        $apbdes = Apbdes::create([
            'tahun' => 2026,
            'jenis' => 'belanja',
            'kode_rekening' => '5.1.2.01',
            'nama_rekening' => 'Belanja ATK',
            'anggaran' => 10000000,
            'realisasi' => 0,
        ]);

        $filename = 'keuangan/bukti/test-uuid-kuitansi.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 dummy kuitansi apbdes');

        $pengeluaran = HistoriPengeluaran::create([
            'apbdes_id' => $apbdes->id,
            'nama_pengeluaran' => 'Pembelian Kertas HVS',
            'jumlah' => 500000,
            'tanggal_pengeluaran' => now()->toDateString(),
            'jenis_transaksi' => 'belanja',
            'file_bukti' => $filename,
            'nama_file_bukti' => 'kuitansi_hvs.pdf',
            'no_bukti' => 'BKT/2026/0001',
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('anggaran.download-bukti', $pengeluaran->id));

        $response->assertStatus(200);
        $this->assertTrue(Storage::disk('local')->exists($filename));
    }

    public function test_unauthorized_user_cannot_download_bukti_pengeluaran()
    {
        $user = User::factory()->create(); // user tanpa permission anggaran.view

        $apbdes = Apbdes::create([
            'tahun' => 2026,
            'jenis' => 'belanja',
            'kode_rekening' => '5.1.2.02',
            'nama_rekening' => 'Belanja Modal',
            'anggaran' => 20000000,
            'realisasi' => 0,
        ]);

        $filename = 'keuangan/bukti/secret-kuitansi.pdf';
        Storage::disk('local')->put($filename, '%PDF-1.4 secret kuitansi');

        $pengeluaran = HistoriPengeluaran::create([
            'apbdes_id' => $apbdes->id,
            'nama_pengeluaran' => 'Pengeluaran Rahasia',
            'jumlah' => 1000000,
            'tanggal_pengeluaran' => now()->toDateString(),
            'jenis_transaksi' => 'belanja',
            'file_bukti' => $filename,
            'nama_file_bukti' => 'secret_kuitansi.pdf',
            'no_bukti' => 'BKT/2026/0002',
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('anggaran.download-bukti', $pengeluaran->id));

        $response->assertStatus(403);
    }

    public function test_download_nonexistent_bukti_returns_404()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('anggaran.view');

        $apbdes = Apbdes::create([
            'tahun' => 2026,
            'jenis' => 'belanja',
            'kode_rekening' => '5.1.2.03',
            'nama_rekening' => 'Belanja Operasional',
            'anggaran' => 5000000,
            'realisasi' => 0,
        ]);

        $pengeluaran = HistoriPengeluaran::create([
            'apbdes_id' => $apbdes->id,
            'nama_pengeluaran' => 'Pengeluaran Tanpa File',
            'jumlah' => 200000,
            'tanggal_pengeluaran' => now()->toDateString(),
            'jenis_transaksi' => 'belanja',
            'file_bukti' => null,
            'no_bukti' => 'BKT/2026/0003',
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('anggaran.download-bukti', $pengeluaran->id));

        $response->assertStatus(404);
    }

    public function test_anggaran_service_stores_bukti_in_private_disk_with_uuid()
    {
        $user = User::factory()->create();

        $apbdes = Apbdes::create([
            'tahun' => 2026,
            'jenis' => 'belanja',
            'kode_rekening' => '5.1.2.04',
            'nama_rekening' => 'Belanja Pemeliharaan',
            'anggaran' => 15000000,
            'realisasi' => 0,
        ]);

        $file = UploadedFile::fake()->create('nota_toko_bangunan.pdf', 800, 'application/pdf');

        $service = app(AnggaranService::class);
        $pengeluaran = $service->storePengeluaran([
            'apbdes_id' => $apbdes->id,
            'nama_pengeluaran' => 'Semen dan Pasir',
            'jumlah' => 2500000,
            'tanggal_pengeluaran' => now()->toDateString(),
            'jenis_transaksi' => 'belanja',
        ], $file);

        $this->assertNotNull($pengeluaran->file_bukti);
        $this->assertStringStartsWith('keuangan/bukti/', $pengeluaran->file_bukti);
        $this->assertTrue(Storage::disk('local')->exists($pengeluaran->file_bukti));

        $basename = basename($pengeluaran->file_bukti);
        $this->assertStringNotContainsString('nota_toko_bangunan', $basename);
        $this->assertMatchesRegularExpression('/^[0-9a-fA-F-]{36}\.pdf$/', $basename);
    }
}
