<?php

namespace Tests\Feature;

use App\Models\DesaSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DesaSettingsSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    public function test_reset_route_has_been_removed(): void
    {
        $superAdmin = $this->userWithRole('Super Admin');

        $response = $this->actingAs($superAdmin)->post('/settings/desa/reset');
        $this->assertTrue(in_array($response->getStatusCode(), [404, 405], true));
    }

    public function test_viewer_with_settings_view_is_blocked_from_mutating_exporting_or_importing(): void
    {
        $viewer = $this->userWithRole('Viewer');

        $setting = DesaSetting::setValue('logo_desa', null, 'image', 'logo');

        $this->actingAs($viewer)->get(route('settings.desa'))->assertRedirect(route('settings.index'));

        $this->actingAs($viewer)
            ->put(route('settings.desa.update'), [
                'settings' => [
                    ['key' => 'nama_desa', 'value' => 'Hacked', 'type' => 'text', 'group' => 'general'],
                ],
            ])
            ->assertStatus(403);

        $this->actingAs($viewer)
            ->put(route('settings.desa.update-setting', $setting->key), [
                'value' => 'Hacked',
            ])
            ->assertStatus(403);

        $this->actingAs($viewer)->get(route('settings.desa.export'))->assertStatus(403);

        $jsonFile = UploadedFile::fake()->createWithContent('settings.json', '[]');
        $this->actingAs($viewer)
            ->post(route('settings.desa.import'), ['file' => $jsonFile])
            ->assertStatus(403);
    }

    public function test_dangerous_uploads_svg_php_polyglot_and_oversized_are_rejected(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'public']);

        $admin = $this->userWithRole('Admin Desa');
        $logoSetting = DesaSetting::setValue('logo_desa', null, 'image', 'logo');

        // 1. SVG payload rejected
        $svg = UploadedFile::fake()->createWithContent(
            'malicious.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>'
        );
        $this->actingAs($admin)
            ->post(route('settings.desa.update-setting', $logoSetting->key), [
                '_method' => 'PUT',
                'file' => $svg,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 2. PHP polyglot with image header / double extension rejected
        $phpPolyglot = UploadedFile::fake()->createWithContent(
            'shell.php',
            "GIF89a<?php echo 'pwn'; ?>"
        );
        $this->actingAs($admin)
            ->post(route('settings.desa.update-setting', $logoSetting->key), [
                '_method' => 'PUT',
                'file' => $phpPolyglot,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $phpDisguisedAsPng = UploadedFile::fake()->createWithContent(
            'avatar.png',
            "\x89PNG\r\n\x1a\n<?php system('id'); ?>"
        );
        $this->actingAs($admin)
            ->post(route('settings.desa.update-setting', $logoSetting->key), [
                '_method' => 'PUT',
                'file' => $phpDisguisedAsPng,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 3. Oversized image (> 2MB) rejected
        $oversized = UploadedFile::fake()->image('huge.png')->size(2500);
        $this->actingAs($admin)
            ->post(route('settings.desa.update-setting', $logoSetting->key), [
                '_method' => 'PUT',
                'file' => $oversized,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 4. Valid PNG succeeds with UUID filename on explicit public disk
        $validPng = UploadedFile::fake()->image('logo-desa.png', 100, 100);
        $res = $this->actingAs($admin)
            ->post(route('settings.desa.update-setting', $logoSetting->key), [
                '_method' => 'PUT',
                'file' => $validPng,
            ], ['Accept' => 'application/json']);

        $res->assertStatus(200);
        $storedValue = (string) $logoSetting->fresh()->value;
        $this->assertMatchesRegularExpression('#/logos/[0-9a-f\-]{36}\.png$#i', $storedValue);
    }
}
