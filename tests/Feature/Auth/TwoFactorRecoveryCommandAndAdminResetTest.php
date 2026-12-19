<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class TwoFactorRecoveryCommandAndAdminResetTest extends TestCase
{
    use RefreshDatabase;

    private TwoFactorService $twoFactorService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->twoFactorService = new TwoFactorService;
    }

    private function createTargetWithTwoFactorAndSession(string $role = 'Staf Desa'): User
    {
        $user = User::factory()->create(['password' => Hash::make(Str::random(24))]);
        $user->assignRole($role);
        $user->forceFill([
            'two_factor_secret' => $this->twoFactorService->generateSecretKey(),
            'two_factor_recovery_codes' => $this->twoFactorService->hashRecoveryCodes($this->twoFactorService->generateRecoveryCodes()),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_timestep' => 123456,
        ])->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->insert([
                'id' => Str::random(40),
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'phpunit',
                'payload' => base64_encode('dummy'),
                'last_activity' => now()->timestamp,
            ]);
        }

        return $user;
    }

    public function test_super_admin_can_reset_other_users_2fa_with_strict_step_up_and_revokes_sessions(): void
    {
        $superAdmin = User::factory()->create(['password' => Hash::make(Str::random(24))]);
        $superAdmin->assignRole('Super Admin');

        $target = $this->createTargetWithTwoFactorAndSession('Admin Desa');
        $oldRemember = $target->remember_token;

        // Tanpa step-up strict -> redirect ke step-up strict
        $this->actingAs($superAdmin)
            ->withSession([
                'auth.step_up_user_id' => $superAdmin->id,
                'auth.step_up_totp_at' => now()->timestamp,
            ])
            ->post(route('settings.users.reset-2fa', $target))
            ->assertRedirect(route('step-up.show', ['tier' => 'strict']));

        $this->assertTrue($target->fresh()->hasTwoFactorEnabled());

        // Dengan step-up strict -> berhasil & mencabut seluruh sesi target
        $this->actingAs($superAdmin)
            ->withSession([
                'auth.step_up_user_id' => $superAdmin->id,
                'auth.step_up_totp_at' => now()->timestamp,
                'auth.step_up_strict_at' => now()->timestamp,
            ])
            ->post(route('settings.users.reset-2fa', $target))
            ->assertRedirect();

        $fresh = $target->fresh();
        $this->assertFalse($fresh->hasTwoFactorEnabled());
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->assertNull($fresh->two_factor_last_used_timestep);
        $this->assertNotSame($oldRemember, $fresh->remember_token);

        if (Schema::hasTable('sessions')) {
            $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
        }

        $this->assertNotNull(Activity::query()->where('log_name', 'rbac')->where('event', 'two_factor_reset_by_admin')->first());
        $this->assertNotNull(Activity::query()->where('log_name', 'auth')->where('event', 'two_factor_reset_by_admin')->first());
    }

    public function test_non_super_admin_and_self_reset_via_admin_endpoint_are_forbidden(): void
    {
        $adminDesa = User::factory()->create(['password' => Hash::make(Str::random(24))]);
        $adminDesa->assignRole('Admin Desa');

        $superAdmin = User::factory()->create(['password' => Hash::make(Str::random(24))]);
        $superAdmin->assignRole('Super Admin');

        $target = $this->createTargetWithTwoFactorAndSession('Staf Desa');

        $this->actingAs($adminDesa)
            ->withSession([
                'auth.step_up_user_id' => $adminDesa->id,
                'auth.step_up_strict_at' => now()->timestamp,
            ])
            ->post(route('settings.users.reset-2fa', $target))
            ->assertForbidden();

        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->actingAs($superAdmin)
            ->withSession([
                'auth.step_up_user_id' => $superAdmin->id,
                'auth.step_up_strict_at' => now()->timestamp,
            ])
            ->post(route('settings.users.reset-2fa', $superAdmin))
            ->assertForbidden();

        $this->assertTrue($target->fresh()->hasTwoFactorEnabled());
    }

    public function test_user_reset_2fa_cli_rejects_non_interactive_and_resets_when_confirmed(): void
    {
        $target = $this->createTargetWithTwoFactorAndSession('Super Admin');

        // Menolak --no-interaction
        $this->artisan('user:reset-2fa', ['email' => $target->email, '--no-interaction' => true])
            ->assertFailed();
        $this->assertTrue($target->fresh()->hasTwoFactorEnabled());

        // Dibatalkan jika konfirmasi false
        $this->artisan('user:reset-2fa', ['email' => $target->email])
            ->expectsConfirmation("Yakin ingin mereset 2FA dan mencabut seluruh sesi aktif untuk {$target->email}?", 'no')
            ->assertFailed();
        $this->assertTrue($target->fresh()->hasTwoFactorEnabled());

        // Berhasil jika dikonfirmasi yes
        $this->artisan('user:reset-2fa', ['email' => $target->email])
            ->expectsConfirmation("Yakin ingin mereset 2FA dan mencabut seluruh sesi aktif untuk {$target->email}?", 'yes')
            ->assertSuccessful();

        $this->assertFalse($target->fresh()->hasTwoFactorEnabled());
        $this->assertNull($target->fresh()->two_factor_secret);
        if (Schema::hasTable('sessions')) {
            $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
        }

        $this->assertNotNull(Activity::query()->where('log_name', 'rbac')->where('event', 'two_factor_reset_cli')->first());
    }

    public function test_settings_users_list_includes_two_factor_enabled_boolean_without_secret(): void
    {
        $superAdmin = User::factory()->create(['password' => Hash::make(Str::random(24))]);
        $superAdmin->assignRole('Super Admin');

        $target = $this->createTargetWithTwoFactorAndSession('Staf Desa');
        $rawSecret = $target->two_factor_secret;

        $response = $this->actingAs($superAdmin)->get(route('settings.index'));
        $response->assertOk();

        $content = $response->getContent();
        $this->assertStringNotContainsString($rawSecret, $content);
        $this->assertStringNotContainsString('two_factor_secret', $content);
        $this->assertStringNotContainsString('two_factor_recovery_codes', $content);
        $this->assertStringContainsString('two_factor_enabled', $content);
    }
}
