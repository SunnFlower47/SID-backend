<?php

namespace Tests\Feature\Storage;

use App\Models\Pengaduan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PengaduanStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Permission::firstOrCreate(['name' => 'pengaduan.view', 'guard_name' => 'web']);
    }

    public function test_authorized_user_can_view_pengaduan_photo_from_private_disk()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('pengaduan.view');

        $filename = 'pengaduan/test-uuid-photo.jpg';
        Storage::disk('local')->put($filename, 'dummy-image-binary-content');

        $pengaduan = Pengaduan::create([
            'nama_pelapor' => 'Warga Cibatu',
            'nik_pelapor' => '3205010101900003',
            'telepon' => '081234567890',
            'alamat' => 'RT 01 RW 02 Cibatu',
            'kategori' => 'infrastruktur',
            'judul' => 'Jalan Berlubang',
            'deskripsi' => 'Mohon diperbaiki segera.',
            'prioritas' => 'sedang',
            'status' => 'baru',
            'foto' => [$filename],
        ]);

        $response = $this->actingAs($user)
            ->get(route('pengaduan.foto', [$pengaduan->id, 0]));

        $response->assertStatus(200);
        $this->assertTrue(Storage::disk('local')->exists($filename));
    }

    public function test_unauthorized_user_cannot_view_pengaduan_photo()
    {
        $user = User::factory()->create(); // user tanpa permission pengaduan.view

        $filename = 'pengaduan/secret-complaint.jpg';
        Storage::disk('local')->put($filename, 'secret-content');

        $pengaduan = Pengaduan::create([
            'nama_pelapor' => 'Warga Cibatu 2',
            'nik_pelapor' => '3205010101900004',
            'telepon' => '081234567891',
            'alamat' => 'RT 02 RW 02 Cibatu',
            'kategori' => 'keamanan',
            'judul' => 'Laporan Rahasia',
            'deskripsi' => 'Pengaduan sensitif.',
            'prioritas' => 'tinggi',
            'status' => 'baru',
            'foto' => [$filename],
        ]);

        $response = $this->actingAs($user)
            ->get(route('pengaduan.foto', [$pengaduan->id, 0]));

        $response->assertStatus(403);
    }

    public function test_view_nonexistent_photo_index_returns_404()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('pengaduan.view');

        $pengaduan = Pengaduan::create([
            'nama_pelapor' => 'Warga Cibatu 3',
            'alamat' => 'RT 03 RW 02 Cibatu',
            'kategori' => 'kebersihan',
            'judul' => 'Sampah Liar',
            'deskripsi' => 'Tumpukan sampah.',
            'prioritas' => 'rendah',
            'status' => 'baru',
            'foto' => ['pengaduan/sample.jpg'],
        ]);

        $response = $this->actingAs($user)
            ->get(route('pengaduan.foto', [$pengaduan->id, 99])); // index 99 does not exist

        $response->assertStatus(404);
    }

    public function test_api_submit_pengaduan_stores_photo_in_private_disk_with_uuid()
    {
        $file = UploadedFile::fake()->image('bukti_rusak.jpg', 600, 400);

        $payload = [
            'nama_pelapor' => 'Pelapor Online',
            'nik_pelapor' => '3205010101900005',
            'telepon' => '081299998888',
            'email' => 'pelapor@cibatu.desa.id',
            'alamat' => 'Dusun 1 RT 01 Cibatu',
            'kategori' => 'infrastruktur',
            'judul' => 'Jembatan Retak',
            'deskripsi' => 'Jembatan retak setelah banjir.',
            'prioritas' => 'tinggi',
            'foto' => [$file],
        ];

        $response = $this->withoutMiddleware()
            ->postJson('/api/v1/pengaduan/submit', $payload);

        $response->assertStatus(200);

        $pengaduan = Pengaduan::where('judul', 'Jembatan Retak')->first();
        $this->assertNotNull($pengaduan);
        $this->assertNotEmpty($pengaduan->foto);

        $storedPath = $pengaduan->foto[0];
        $this->assertStringStartsWith('pengaduan/', $storedPath);
        $this->assertTrue(Storage::disk('local')->exists($storedPath));

        // Verifikasi nama berkas adalah UUID bukan nama asli file
        $basename = basename($storedPath);
        $this->assertStringNotContainsString('bukti_rusak', $basename);
        $this->assertMatchesRegularExpression('/^[0-9a-fA-F-]{36}\.jpg$/', $basename);
    }

    public function test_api_submit_pengaduan_rejects_non_image_or_oversized_file()
    {
        // 1. File text / php terlarang
        $fakePhp = UploadedFile::fake()->create('exploit.php', 10, 'application/x-php');

        $payload = [
            'nama_pelapor' => 'Attacker',
            'alamat' => 'Unknown',
            'kategori' => 'infrastruktur',
            'judul' => 'Uji Validasi Mime',
            'deskripsi' => 'Testing upload.',
            'prioritas' => 'rendah',
            'foto' => [$fakePhp],
        ];

        $response = $this->withoutMiddleware()
            ->postJson('/api/v1/pengaduan/submit', $payload);

        $response->assertStatus(400);
        $response->assertJsonValidationErrors(['foto.0']);

        // 2. File gambar melebihi batas 2048 KB (misal 3000 KB)
        $oversized = UploadedFile::fake()->image('huge.jpg')->size(3000);
        $payload['foto'] = [$oversized];

        $response2 = $this->withoutMiddleware()
            ->postJson('/api/v1/pengaduan/submit', $payload);

        $response2->assertStatus(400);
        $response2->assertJsonValidationErrors(['foto.0']);
    }

    public function test_api_submit_pengaduan_rejects_more_than_5_photos()
    {
        $photos = [];
        for ($i = 0; $i < 6; $i++) {
            $photos[] = UploadedFile::fake()->image("foto_{$i}.jpg", 200, 200);
        }

        $payload = [
            'nama_pelapor' => 'Spammer',
            'alamat' => 'Unknown',
            'kategori' => 'infrastruktur',
            'judul' => 'Uji Batas Jumlah File',
            'deskripsi' => 'Testing file count.',
            'prioritas' => 'rendah',
            'foto' => $photos,
        ];

        $response = $this->withoutMiddleware()
            ->postJson('/api/v1/pengaduan/submit', $payload);

        $response->assertStatus(400);
        $response->assertJsonValidationErrors(['foto']);
    }
}
