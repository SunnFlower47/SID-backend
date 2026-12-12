<?php

namespace Tests\Feature;

use App\Models\BantuanSosial;
use App\Models\KartuKeluarga;
use App\Models\Penduduk;
use App\Models\PenerimaBantuanSosial;
use App\Models\Pengaduan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PelayananAndMutasiAuthzTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    private function makeBansos(string $status = 'aktif'): BantuanSosial
    {
        return BantuanSosial::create([
            'nama_program' => 'Program Uji '.uniqid(),
            'jenis_bantuan' => 'BLT',
            'deskripsi' => 'Deskripsi program uji',
            'nilai_bantuan' => 300000,
            'periode' => '2026',
            'tanggal_mulai' => now()->subDays(10)->toDateString(),
            'tanggal_selesai' => now()->addDays(30)->toDateString(),
            'status' => $status,
            'kriteria_penerima' => 'Warga kurang mampu',
            'sumber_dana' => 'Dana Desa',
            'kuota_penerima' => 50,
        ]);
    }

    public function test_bantuan_sosial_permissions_staf_create_edit_update_and_scope_bindings(): void
    {
        $noPerm = User::factory()->create();
        $viewer = $this->userWithRole('Viewer');
        $staf = $this->userWithRole('Staf Desa');
        $superAdmin = $this->userWithRole('Super Admin');

        $programAktif = $this->makeBansos('aktif');
        $programSelesai = $this->makeBansos('selesai');

        $penduduk = Penduduk::create([
            'nik' => '3201010101980001',
            'nama' => 'Warga Bansos Dummy',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Purwakarta',
            'tanggal_lahir' => '1998-01-01',
            'alamat' => 'Jl. Dummy',
        ]);

        $penerimaSelesai = PenerimaBantuanSosial::create([
            'bantuan_sosial_id' => $programSelesai->id,
            'penduduk_id' => $penduduk->id,
            'sistem_pembayaran' => 'sekali',
            'nilai_diterima' => 300000,
            'tanggal_penerimaan' => now()->toDateString(),
            'status_penerimaan' => 'aktif',
        ]);

        // Without permission = 403
        $this->actingAs($noPerm)->get(route('bantuan-sosial.index'))->assertStatus(403);
        $this->actingAs($noPerm)->post(route('bantuan-sosial.check-nik'), ['nik' => $penduduk->nik])->assertStatus(403);
        $this->actingAs($noPerm)->get(route('bantuan-sosial.penerima.index', $programAktif))->assertStatus(403);

        // Viewer can view & check-nik, but CANNOT create/edit/delete/manage penerima
        $this->actingAs($viewer)->get(route('bantuan-sosial.index'))->assertStatus(200);
        $this->actingAs($viewer)->get(route('bantuan-sosial.show', $programAktif))->assertStatus(200);
        $this->actingAs($viewer)->post(route('bantuan-sosial.check-nik'), ['nik' => $penduduk->nik])->assertStatus(200);
        $this->actingAs($viewer)->get(route('bantuan-sosial.create'))->assertStatus(403);
        $this->actingAs($viewer)->get(route('bantuan-sosial.edit', $programAktif))->assertStatus(403);
        $this->actingAs($viewer)->delete(route('bantuan-sosial.destroy', $programAktif))->assertStatus(403);
        $this->actingAs($viewer)->get(route('bantuan-sosial.penerima.create', $programAktif))->assertStatus(403);

        // Staf Desa (previously broken by 'pelayanan_informasi') CAN create, store, edit, update program
        $this->actingAs($staf)->get(route('bantuan-sosial.create'))->assertStatus(200);
        $this->actingAs($staf)->post(route('bantuan-sosial.store'), [
            'nama_program' => 'BLT Staf Uji',
            'jenis_bantuan' => 'BLT',
            'deskripsi' => 'Uji simpan oleh Staf Desa',
            'nilai_bantuan' => 300000,
            'periode' => '2026',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'aktif',
            'kriteria_penerima' => 'Keluarga miskin',
            'sumber_dana' => 'Dana Desa',
            'kuota_penerima' => 25,
        ])->assertRedirect(route('bantuan-sosial.index'));

        $this->assertDatabaseHas('bantuan_sosials', ['nama_program' => 'BLT Staf Uji']);

        $this->actingAs($staf)->get(route('bantuan-sosial.edit', $programAktif))->assertStatus(200);
        $this->actingAs($staf)->put(route('bantuan-sosial.update', $programAktif), [
            'nama_program' => 'Program Uji Updated',
            'jenis_bantuan' => 'PKH',
            'deskripsi' => 'Updated by Staf',
            'nilai_bantuan' => 500000,
            'periode' => '2026',
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'aktif',
            'kriteria_penerima' => 'Update',
            'sumber_dana' => 'APBD',
            'kuota_penerima' => 40,
        ])->assertRedirect(route('bantuan-sosial.index'));

        $this->assertDatabaseHas('bantuan_sosials', ['id' => $programAktif->id, 'nama_program' => 'Program Uji Updated']);

        // Scope bindings IDOR guard: accessing penerimaSelesai via programAktif URL must return 404
        $this->actingAs($staf)
            ->get(route('bantuan-sosial.penerima.edit', [$programAktif, $penerimaSelesai]))
            ->assertStatus(404);

        $this->actingAs($staf)
            ->delete(route('bantuan-sosial.penerima.destroy', [$programAktif, $penerimaSelesai]))
            ->assertStatus(404);

        // Super Admin passes all
        $this->actingAs($superAdmin)->get(route('bantuan-sosial.index'))->assertStatus(200);
        $this->actingAs($superAdmin)->get(route('bantuan-sosial.penerima.show', [$programSelesai, $penerimaSelesai]))->assertStatus(200);
    }

    public function test_pengaduan_crud_and_check_domisili_permissions(): void
    {
        $noPerm = User::factory()->create();
        $viewer = $this->userWithRole('Viewer');
        $staf = $this->userWithRole('Staf Desa');
        $superAdmin = $this->userWithRole('Super Admin');

        $pengaduan = Pengaduan::create([
            'nama_pelapor' => 'Pelapor Dummy',
            'nik_pelapor' => '3201010101980002',
            'alamat' => 'Jl. Dummy',
            'kategori' => 'infrastruktur',
            'judul' => 'Jalan Rusak Dummy',
            'deskripsi' => 'Deskripsi dummy',
            'prioritas' => 'sedang',
            'status' => 'baru',
        ]);

        // Without permission = 403
        $this->actingAs($noPerm)->get(route('pengaduan.index'))->assertStatus(403);
        $this->actingAs($noPerm)->get(route('pengaduan.show', $pengaduan))->assertStatus(403);
        $this->actingAs($noPerm)->get(route('admin.surat-pengajuan.check-domisili', ['nik' => '3201010101980002']))->assertStatus(403);

        // Viewer can view pengaduan & check-domisili (has penduduk_domisili.view), CANNOT create/edit/delete pengaduan
        $this->actingAs($viewer)->get(route('pengaduan.index'))->assertStatus(200);
        $this->actingAs($viewer)->get(route('pengaduan.show', $pengaduan))->assertStatus(200);
        $this->actingAs($viewer)->get(route('pengaduan.create'))->assertStatus(403);
        $this->actingAs($viewer)->get(route('pengaduan.edit', $pengaduan))->assertStatus(403);
        $this->actingAs($viewer)->delete(route('pengaduan.destroy', $pengaduan))->assertStatus(403);

        // Staf Desa can create/edit pengaduan and check-domisili (has surat.create/edit)
        $this->actingAs($staf)->get(route('pengaduan.create'))->assertStatus(200);
        $this->actingAs($staf)->get(route('pengaduan.edit', $pengaduan))->assertStatus(200);
        $this->actingAs($staf)->get(route('admin.surat-pengajuan.check-domisili', ['nik' => '3201010101980002']))->assertStatus(200);

        // Super Admin passes all
        $this->actingAs($superAdmin)->get(route('admin.surat-pengajuan.check-domisili', ['nik' => '3201010101980002']))->assertStatus(200);
        $this->actingAs($superAdmin)->delete(route('pengaduan.destroy', $pengaduan))->assertRedirect(route('pengaduan.index'));
    }

    public function test_mutasi_four_ajax_endpoints_permissions_min_length_columns_and_throttle(): void
    {
        $noPerm = User::factory()->create();
        $staf = $this->userWithRole('Staf Desa'); // no mutasi/penduduk/kk permissions
        $admin = $this->userWithRole('Admin Desa');
        $superAdmin = $this->userWithRole('Super Admin');

        $kk = KartuKeluarga::create([
            'nkk' => '3201010101900099',
            'nama_kepala_keluarga' => 'Kepala Dummy Mutasi',
            'alamat' => 'Jl. Mutasi Dummy',
        ]);

        $penduduk = Penduduk::create([
            'nik' => '3201010101900098',
            'nama' => 'Warga Mutasi Dummy',
            'kartu_keluarga_id' => $kk->id,
            'kedudukan_keluarga' => 'KEPALA KELUARGA',
            'jenis_kelamin' => 'L',
            'agama' => 'Islam',
            'tempat_lahir' => 'Purwakarta',
            'tanggal_lahir' => '1990-01-01',
            'alamat' => 'Jl. Mutasi Dummy',
        ]);

        // Unauthorized users get 403 on all 4 endpoints
        foreach ([$noPerm, $staf] as $blocked) {
            $this->actingAs($blocked)->get(route('mutasi.search-kk', ['query' => '3201']))->assertStatus(403);
            $this->actingAs($blocked)->get(route('mutasi.search-penduduk', ['query' => 'Warga']))->assertStatus(403);
            $this->actingAs($blocked)->get(route('mutasi.get-anggota-keluarga', ['nkk' => $kk->nkk]))->assertStatus(403);
            $this->actingAs($blocked)->get(route('mutasi.check-nkk', ['nkk' => $kk->nkk]))->assertStatus(403);
        }

        // Minimum query length (< 3) returns empty result
        $this->actingAs($admin)->get(route('mutasi.search-kk', ['query' => '32']))
            ->assertStatus(200)
            ->assertExactJson([]);

        $this->actingAs($admin)->get(route('mutasi.search-penduduk', ['query' => 'Wa']))
            ->assertStatus(200)
            ->assertExactJson([]);

        $this->actingAs($admin)->get(route('mutasi.check-nkk', ['nkk' => '32']))
            ->assertStatus(200)
            ->assertJson(['exists' => false, 'data' => null]);

        // Valid query (>= 3) returns minimal columns and throttle header
        $resPenduduk = $this->actingAs($admin)->get(route('mutasi.search-penduduk', ['query' => 'Mutasi']));
        $resPenduduk->assertStatus(200);
        $resPenduduk->assertHeader('X-RateLimit-Limit', '60');
        $item = $resPenduduk->json('0');
        $this->assertSame($penduduk->nik, $item['nik']);
        $this->assertArrayNotHasKey('agama', $item);
        $this->assertArrayNotHasKey('tanggal_lahir', $item);
        $this->assertArrayNotHasKey('jenis_kelamin', $item);

        $this->actingAs($superAdmin)->get(route('mutasi.search-kk', ['query' => '3201']))->assertStatus(200)->assertJsonCount(1);
        $this->actingAs($superAdmin)->get(route('mutasi.get-anggota-keluarga', ['nkk' => $kk->nkk]))->assertStatus(200)->assertJsonCount(1);
        $this->actingAs($superAdmin)->get(route('mutasi.check-nkk', ['nkk' => $kk->nkk]))->assertStatus(200)->assertJson(['exists' => true]);
    }
}
