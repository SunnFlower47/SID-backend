<?php

namespace Tests\Feature\Auth;

use App\Console\Commands\CreateSuperAdminCommand;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SeederAndSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_roles_and_permissions_seeder_in_production_seeds_rbac_but_creates_no_users(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        Config::set('app.env', 'production');

        $initialUsers = User::count();

        $this->artisan('db:seed', [
            '--class' => RolesAndPermissionsSeeder::class,
            '--force' => true,
        ])->assertExitCode(0);

        $this->assertSame($initialUsers, User::count());
        $this->assertDatabaseMissing('users', ['email' => 'superadmin@desacibatu.com']);
        $this->assertTrue(Role::where('name', 'Super Admin')->exists());
        $this->assertTrue(Role::where('name', 'Admin Desa')->exists());
        $this->assertTrue(Role::where('name', 'Staf Desa')->exists());
        $this->assertTrue(Role::where('name', 'Kepala Desa')->exists());
        $this->assertTrue(Role::where('name', 'Viewer')->exists());
    }

    public function test_seeder_in_local_never_uses_literal_password_and_uses_env_or_random_once(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        Config::set('app.env', 'local');
        Config::set('auth.dev_default_user_password', null);

        $this->artisan('db:seed', [
            '--class' => RolesAndPermissionsSeeder::class,
            '--force' => true,
        ])
            ->expectsOutputToContain('Kata sandi sementara akun dev (hanya ditampilkan sekali):')
            ->assertExitCode(0);

        $superAdmin = User::where('email', 'superadmin@desacibatu.com')->firstOrFail();
        $this->assertFalse(Hash::check('password', $superAdmin->password));

        // Jika DEV_DEFAULT_USER_PASSWORD diatur, seeder memakai nilai env tersebut untuk akun dev baru
        User::query()->delete();
        $configuredDevInput = Str::random(16);
        Config::set('auth.dev_default_user_password', $configuredDevInput);

        $this->artisan('db:seed', [
            '--class' => RolesAndPermissionsSeeder::class,
            '--force' => true,
        ])->assertExitCode(0);

        $seededWithEnv = User::where('email', 'superadmin@desacibatu.com')->firstOrFail();
        $this->assertTrue(Hash::check($configuredDevInput, $seededWithEnv->password));
    }

    public function test_create_super_admin_command_refuses_non_interactive_and_has_no_password_option(): void
    {
        $command = new CreateSuperAdminCommand;
        $this->assertFalse($command->getDefinition()->hasOption('password'));

        $this->artisan('user:create-super-admin', [
            'name' => 'Pemulihan Non Interaktif',
            'email' => 'noninteraktif@example.test',
            '--no-interaction' => true,
        ])->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'noninteraktif@example.test']);
    }

    public function test_create_super_admin_command_rejects_short_password_and_creates_super_admin_with_rbac_audit(): void
    {
        // 1. Tolak kata sandi < 12 karakter
        $shortInput = Str::random(9);
        $this->artisan('user:create-super-admin', [
            'name' => 'Admin Darurat',
            'email' => 'darurat@example.test',
        ])
            ->expectsQuestion('Masukkan kata sandi Super Admin (minimal 12 karakter)', $shortInput)
            ->expectsQuestion('Konfirmasi kata sandi Super Admin', $shortInput)
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'darurat@example.test']);

        // 2. Sukses dengan kata sandi >= 12 karakter, role Super Admin, dan catatan audit RBAC tanpa password
        $validInput = Str::random(20);

        $this->artisan('user:create-super-admin', [
            'name' => 'Admin Darurat',
            'email' => 'darurat@example.test',
        ])
            ->expectsQuestion('Masukkan kata sandi Super Admin (minimal 12 karakter)', $validInput)
            ->expectsQuestion('Konfirmasi kata sandi Super Admin', $validInput)
            ->assertExitCode(0);

        $user = User::where('email', 'darurat@example.test')->firstOrFail();
        $this->assertTrue(Hash::check($validInput, $user->password));
        $this->assertTrue($user->hasRole('Super Admin'));

        $audit = Activity::where('log_name', 'rbac')
            ->where('subject_id', $user->id)
            ->where('subject_type', User::class)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('user.create_super_admin_cli', $audit->getExtraProperty('action'));
        $this->assertSame('Super Admin', $audit->getExtraProperty('role'));
        $this->assertStringNotContainsString($validInput, $audit->toJson());
    }
}
