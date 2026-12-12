<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppVersionVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_app_version_matches_root_version_file(): void
    {
        $fileVersion = trim((string) file_get_contents(base_path('VERSION')));

        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $fileVersion);
        $this->assertSame($fileVersion, config('app.version'));
    }

    public function test_authenticated_admin_receives_app_version_prop(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->where('app_version', config('app.version'))
        );
    }

    public function test_public_pages_do_not_expose_app_version(): void
    {
        $version = (string) config('app.version');
        $this->assertNotSame('', $version);

        foreach (['/', '/login', '/kebijakan-privasi', '/ketentuan-layanan'] as $path) {
            $response = $this->get($path);

            $response->assertStatus(200);
            $response->assertDontSee($version, false);
            $response->assertDontSee('"app_version"', false);

            foreach ($response->headers->all() as $values) {
                foreach ($values as $value) {
                    $this->assertStringNotContainsString($version, (string) $value);
                }
            }
        }
    }

    public function test_health_endpoint_up_does_not_expose_app_version(): void
    {
        $version = (string) config('app.version');

        $response = $this->get('/up');

        $response->assertStatus(200);
        $response->assertDontSee($version, false);

        foreach ($response->headers->all() as $values) {
            foreach ($values as $value) {
                $this->assertStringNotContainsString($version, (string) $value);
            }
        }
    }

    public function test_public_manifest_does_not_expose_app_version(): void
    {
        $version = (string) config('app.version');

        $response = $this->get('/manifest.json');

        $response->assertStatus(200);
        $response->assertDontSee($version, false);

        foreach ($response->headers->all() as $values) {
            foreach ($values as $value) {
                $this->assertStringNotContainsString($version, (string) $value);
            }
        }
    }
}
