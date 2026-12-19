<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\TwoFactorService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TwoFactorStepUpTest extends TestCase
{
    use RefreshDatabase;

    private Google2FA $google2fa;

    private TwoFactorService $twoFactorService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->google2fa = new Google2FA;
        $this->twoFactorService = new TwoFactorService($this->google2fa);
        config(['auth.two_factor.step_up_timeout' => 300]);
        RateLimiter::clear('2fa-ip|127.0.0.1');
    }

    private function makeVerifiedUser(string $role = 'Super Admin', bool $withTwoFactor = true): array
    {
        $password = Str::random(24);
        $secret = $withTwoFactor ? $this->twoFactorService->generateSecretKey() : null;

        $user = User::factory()->create([
            'password' => Hash::make($password),
        ]);
        $user->assignRole($role);

        if ($withTwoFactor) {
            $user->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_confirmed_at' => now(),
                'two_factor_last_used_timestep' => null,
            ])->save();
        }

        $this->actingAs($user)->withSession([
            'auth.two_factor_verified' => true,
            'auth.two_factor_verified_user_id' => $user->id,
        ]);

        return [$user, $password, $secret];
    }

    public function test_totp_tier_protects_role_mutations_and_audit_clear_and_expires_after_300s(): void
    {
        [$admin, , $secret] = $this->makeVerifiedUser('Super Admin');
        $viewerRole = Role::findByName('Viewer');

        // Tanpa step-up -> redirect ke step-up totp (JSON 423)
        $this->post(route('settings.roles.create'), ['name' => 'Role Baru', 'permissions' => []])
            ->assertRedirect(route('step-up.show', ['tier' => 'totp']));
        $this->postJson(route('audit-log.clear'))
            ->assertStatus(423);

        // Step-up TOTP sukses
        $otp = $this->google2fa->getCurrentOtp($secret);
        $this->post(route('step-up.confirm'), [
            'tier' => 'totp',
            'code' => $otp,
        ])->assertSessionHasNoErrors();

        $this->assertNotNull(Activity::query()->where('event', 'two_factor_step_up_confirmed')->first());

        // Sekarang aksi tier totp diizinkan
        $this->put(route('settings.roles.update', $viewerRole), [
            'name' => 'Viewer',
            'permissions' => [],
        ])->assertRedirect();

        // Namun tier totp TIDAK boleh lolos ke rute tier strict (backup download/restore/delete)
        $this->get(route('backup.download', ['filename' => 'dummy.zip']))
            ->assertRedirect(route('step-up.show', ['tier' => 'strict']));
        $this->postJson(route('backup.restore'), ['filename' => 'dummy.zip'])
            ->assertStatus(423);
        $this->deleteJson(route('backup.delete', ['filename' => 'dummy.zip']))
            ->assertStatus(423);

        // Setelah 301 detik -> step-up kedaluwarsa
        $this->travel(301)->seconds();
        $this->postJson(route('audit-log.clear'))->assertStatus(423);
    }

    public function test_strict_tier_requires_both_password_and_totp_and_protects_super_admin_mutations(): void
    {
        [$actor, $password, $secret] = $this->makeVerifiedUser('Super Admin');
        $superAdminRole = Role::findByName('Super Admin');

        // Step-up totp saja tidak cukup untuk membuat Super Admin baru
        $otp1 = $this->google2fa->oathTotp($secret, intdiv(now()->timestamp, 30));
        $this->post(route('step-up.confirm'), [
            'tier' => 'totp',
            'code' => $otp1,
        ])->assertSessionHasNoErrors();

        $newUserPass = Str::random(24);
        $this->post(route('settings.users.create'), [
            'name' => 'Calon Super Admin',
            'email' => 'calon-sa@desa.test',
            'password' => $newUserPass,
            'password_confirmation' => $newUserPass,
            'role' => $superAdminRole->id,
        ])->assertRedirect(route('step-up.show', ['tier' => 'strict']));

        // Majukan 31 detik agar kode TOTP baru berbeda dari sebelumnya
        $this->travel(31)->seconds();
        $otp2 = $this->google2fa->oathTotp($secret, intdiv(now()->timestamp, 30));

        // Password salah + TOTP benar -> ditolak
        $this->post(route('step-up.confirm'), [
            'tier' => 'strict',
            'password' => Str::random(16),
            'code' => $otp2,
        ])->assertSessionHasErrors('code');

        // Password benar + TOTP salah -> ditolak
        $this->post(route('step-up.confirm'), [
            'tier' => 'strict',
            'password' => $password,
            'code' => '000000',
        ])->assertSessionHasErrors('code');

        // Password benar + TOTP benar -> lolos strict
        $this->post(route('step-up.confirm'), [
            'tier' => 'strict',
            'password' => $password,
            'code' => $otp2,
        ])->assertSessionHasNoErrors();

        // Sekarang pembuatan akun Super Admin berhasil
        $this->post(route('settings.users.create'), [
            'name' => 'Calon Super Admin',
            'email' => 'calon-sa@desa.test',
            'password' => $newUserPass,
            'password_confirmation' => $newUserPass,
            'role' => $superAdminRole->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'calon-sa@desa.test']);
    }

    public function test_unauthorized_user_gets_403_before_step_up_prompt(): void
    {
        $this->makeVerifiedUser('Admin Desa');

        $this->get(route('backup.download', ['filename' => 'dummy.zip']))->assertForbidden();
        $this->post(route('backup.restore'), ['filename' => 'dummy.zip'])->assertForbidden();
        $this->delete(route('backup.delete', ['filename' => 'dummy.zip']))->assertForbidden();
    }

    public function test_non_enrolled_user_during_opt_in_can_satisfy_step_up_with_current_password(): void
    {
        [, $password] = $this->makeVerifiedUser('Super Admin', withTwoFactor: false);

        // Password salah ditolak
        $this->post(route('step-up.confirm'), [
            'tier' => 'strict',
            'password' => Str::random(16),
        ])->assertSessionHasErrors('code');

        // Password benar lolos
        $this->post(route('step-up.confirm'), [
            'tier' => 'strict',
            'password' => $password,
        ])->assertSessionHasNoErrors();

        $this->assertNotNull(session('auth.step_up_strict_at'));
    }
}
