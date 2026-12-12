<?php

namespace Tests\Feature;

use App\Models\Pengaduan;
use App\Models\SuratPengajuan;
use App\Models\User;
use App\Models\UserNotificationRead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationAndPublicPengaduanSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    public function test_notifications_are_filtered_by_module_permissions_and_per_user_read_state(): void
    {
        $noPerm = User::factory()->create();
        $stafA = $this->userWithRole('Staf Desa');
        $stafB = $this->userWithRole('Staf Desa');

        $surat = SuratPengajuan::create([
            'jenis_surat' => 'keterangan-domisili',
            'nomor_pengajuan' => 'REQ-NOTIF-001',
            'keperluan' => 'Uji Notif',
            'tanggal_surat' => now()->toDateString(),
            'status' => 'selesai',
            'nik_pengaju' => '3201010101970001',
            'nama_pengaju' => 'Warga Notif',
        ]);

        $pengaduan = Pengaduan::create([
            'nama_pelapor' => 'Pelapor Notif',
            'alamat' => 'Jl. Dummy',
            'kategori' => 'kebersihan',
            'judul' => 'Sampah Menumpuk',
            'deskripsi' => 'Deskripsi dummy',
            'prioritas' => 'sedang',
            'status' => 'baru',
        ]);

        // User without surat.view/pengaduan.view sees empty feed & 0 counts
        $this->actingAs($noPerm)
            ->getJson(route('notifications.index'))
            ->assertStatus(200)
            ->assertJsonPath('data.total_count', 0)
            ->assertJsonPath('data.unread_count', 0);

        $this->actingAs($noPerm)
            ->getJson(route('notifications.counts'))
            ->assertStatus(200)
            ->assertJsonPath('data.total_count', 0);

        // User without module permission gets 403 on mark-read
        $this->actingAs($noPerm)
            ->postJson(route('notifications.mark-read'), ['type' => 'surat', 'id' => $surat->id])
            ->assertStatus(403);

        $this->actingAs($noPerm)
            ->postJson(route('notifications.mark-read'), ['type' => 'pengaduan', 'id' => $pengaduan->id])
            ->assertStatus(403);

        // Staf A marks surat as read:
        // 1. Succeeds (200)
        // 2. Does NOT mutate SuratPengajuan business status ('selesai' remains 'selesai')
        // 3. Only affects Staf A's unread count; Staf B still sees it unread
        $this->actingAs($stafA)
            ->postJson(route('notifications.mark-read'), ['type' => 'surat', 'id' => $surat->id])
            ->assertStatus(200);

        $this->assertSame('selesai', $surat->fresh()->status);

        $this->actingAs($stafA)
            ->getJson(route('notifications.counts'))
            ->assertStatus(200)
            ->assertJsonPath('data.surat_count', 0)
            ->assertJsonPath('data.pengaduan_count', 1);

        $this->actingAs($stafB)
            ->getJson(route('notifications.counts'))
            ->assertStatus(200)
            ->assertJsonPath('data.surat_count', 1)
            ->assertJsonPath('data.pengaduan_count', 1);

        // Marking another user's notification (user_id mismatch or foreign read record) is rejected with 403
        $readRecordA = UserNotificationRead::where('user_id', $stafA->id)->firstOrFail();

        $this->actingAs($stafB)
            ->postJson(route('notifications.mark-read'), [
                'type' => 'surat',
                'id' => $surat->id,
                'user_id' => $stafA->id,
            ])
            ->assertStatus(403);

        $this->actingAs($stafB)
            ->postJson(route('notifications.mark-read'), [
                'type' => 'surat',
                'id' => $surat->id,
                'notification_read_id' => $readRecordA->id,
            ])
            ->assertStatus(403);
    }

    public function test_public_pengaduan_submit_ignores_mass_assignment_of_admin_fields(): void
    {
        $admin = $this->userWithRole('Super Admin');

        $response = $this->withoutMiddleware()
            ->postJson('/api/v1/pengaduan/submit', [
                'nama_pelapor' => 'Warga Penguji',
                'nik_pelapor' => '3201010101970099',
                'telepon' => '081200001111',
                'email' => 'warga-uji@example.test',
                'alamat' => 'Jl. Pengujian No. 10',
                'kategori' => 'infrastruktur',
                'judul' => 'Uji Mass Assignment',
                'deskripsi' => 'Laporan uji keamanan mass assignment.',
                'lokasi' => 'RT 01 RW 01',
                'prioritas' => 'tinggi',
                // Malicious admin-only fields that MUST be ignored
                'status' => 'selesai',
                'tanggapan' => 'Tanggapan palsu dari publik',
                'tanggal_tanggapan' => '2026-01-01 00:00:00',
                'user_id' => $admin->id,
            ]);

        $response->assertStatus(200);

        $pengaduan = Pengaduan::where('judul', 'Uji Mass Assignment')->firstOrFail();
        $this->assertSame('baru', $pengaduan->status);
        $this->assertNull($pengaduan->tanggapan);
        $this->assertNull($pengaduan->tanggal_tanggapan);
        $this->assertNull($pengaduan->user_id);
    }
}
