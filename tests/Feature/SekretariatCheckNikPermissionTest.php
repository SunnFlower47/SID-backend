<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SekretariatCheckNikPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'kader_pemberdayaan.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'anggota_bpd.view', 'guard_name' => 'web']);
    }

    public function test_kader_check_nik_rejects_unauthenticated(): void
    {
        $response = $this->getJson('/sekretariat/kader-pemberdayaan/api/check-nik?nik=3201010101900001');
        $response->assertStatus(401);
    }

    public function test_kader_check_nik_rejects_authenticated_user_without_permission(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/sekretariat/kader-pemberdayaan/api/check-nik?nik=3201010101900001');
        $response->assertStatus(403);
    }

    public function test_kader_check_nik_allows_user_with_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('kader_pemberdayaan.view');

        $response = $this->actingAs($user)->getJson('/sekretariat/kader-pemberdayaan/api/check-nik?nik=3201010101900001');
        $response->assertStatus(200);
        $response->assertJsonStructure(['exists', 'kader']);
    }

    public function test_anggota_bpd_check_nik_rejects_unauthenticated(): void
    {
        $response = $this->getJson('/sekretariat/anggota-bpd/api/check-nik?nik=3201010101900001');
        $response->assertStatus(401);
    }

    public function test_anggota_bpd_check_nik_rejects_authenticated_user_without_permission(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/sekretariat/anggota-bpd/api/check-nik?nik=3201010101900001');
        $response->assertStatus(403);
    }

    public function test_anggota_bpd_check_nik_allows_user_with_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('anggota_bpd.view');

        $response = $this->actingAs($user)->getJson('/sekretariat/anggota-bpd/api/check-nik?nik=3201010101900001');
        $response->assertStatus(200);
        $response->assertJsonStructure(['exists', 'anggota']);
    }
}
