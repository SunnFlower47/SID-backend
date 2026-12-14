<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CreateSuperAdminCommand extends Command
{
    protected $signature = 'user:create-super-admin
        {name : Nama lengkap akun Super Admin}
        {email : Alamat email unik akun Super Admin}';

    protected $description = 'Membuat akun Super Admin secara interaktif aman untuk inisialisasi produksi atau pemulihan akses';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Perintah user:create-super-admin wajib dijalankan secara interaktif (tanpa --no-interaction).');

            return self::FAILURE;
        }

        $name = trim((string) $this->argument('name'));
        $email = strtolower(trim((string) $this->argument('email')));

        $identityValidator = Validator::make([
            'name' => $name,
            'email' => $email,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        ]);

        if ($identityValidator->fails()) {
            foreach ($identityValidator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $password = (string) $this->secret('Masukkan kata sandi Super Admin (minimal 12 karakter)');
        $passwordConfirmation = (string) $this->secret('Konfirmasi kata sandi Super Admin');

        $passwordValidator = Validator::make([
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        if ($passwordValidator->fails()) {
            foreach ($passwordValidator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $role = Role::firstOrCreate([
            'name' => 'Super Admin',
            'guard_name' => 'web',
        ]);

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
        ]);

        $user->syncRoles([$role->name]);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        activity('rbac')
            ->performedOn($user)
            ->withProperties([
                'action' => 'user.create_super_admin_cli',
                'target_user_id' => $user->id,
                'role' => $role->name,
                'via' => 'artisan',
            ])
            ->log('Membuat akun Super Admin melalui perintah Artisan');

        $this->info("Akun Super Admin berhasil dibuat (ID: {$user->id}, email: {$user->email}).");

        return self::SUCCESS;
    }
}
