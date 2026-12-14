<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthDoorsClosedTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_csrf_token_and_redundant_cache_endpoints_are_removed(): void
    {
        $this->getJson('/api/v1/csrf-token')->assertStatus(404);

        $this->assertFalse(Route::has('clear-cache'));
        $this->assertFalse(Route::has('clear-optimization-cache'));
        $this->post('/clear-cache')->assertStatus(404);
        $this->post('/clear-optimization-cache')->assertStatus(404);
    }

    public function test_orphan_unrouted_auth_and_admin_user_controllers_are_removed(): void
    {
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Auth/RegisteredUserController.php'));
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Tenant/Admin/UserController.php'));

        $this->get('/register')->assertStatus(404);
        $this->get('/verify-email')->assertStatus(404);
    }

    public function test_settings_clear_cache_requires_settings_edit_permission(): void
    {
        Permission::firstOrCreate(['name' => 'settings.edit', 'guard_name' => 'web']);
        $adminRole = Role::firstOrCreate(['name' => 'Admin Desa', 'guard_name' => 'web']);
        $adminRole->givePermissionTo('settings.edit');
        $stafRole = Role::firstOrCreate(['name' => 'Staf Desa', 'guard_name' => 'web']);

        $this->post(route('settings.clear-cache'))->assertRedirect('/login');

        $staf = User::factory()->create();
        $staf->assignRole($stafRole);
        $this->actingAs($staf)
            ->post(route('settings.clear-cache'))
            ->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole($adminRole);
        $this->actingAs($admin)
            ->from('/settings')
            ->post(route('settings.clear-cache'))
            ->assertRedirect('/settings')
            ->assertSessionHas('success');
    }
}
