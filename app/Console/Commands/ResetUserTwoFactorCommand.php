<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\SessionRevocationService;
use App\Services\Auth\TwoFactorService;
use Illuminate\Console\Command;

class ResetUserTwoFactorCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user:reset-2fa {email : Alamat email akun pengguna}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reset autentikasi dua faktor (2FA/TOTP) pengguna secara darurat melalui CLI server interaktif';

    /**
     * Execute the console command.
     */
    public function handle(TwoFactorService $twoFactorService, SessionRevocationService $sessionRevocation): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Perintah ini hanya boleh dijalankan secara interaktif di CLI server (dilarang menggunakan --no-interaction).');

            return self::FAILURE;
        }

        $email = trim((string) $this->argument('email'));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error("Pengguna dengan email '{$email}' tidak ditemukan.");

            return self::FAILURE;
        }

        $roles = $user->getRoleNames()->implode(', ') ?: '(tanpa role)';
        $status = $user->hasTwoFactorEnabled() ? 'AKTIF' : 'TIDAK AKTIF';

        $this->table(
            ['ID', 'Nama', 'Email', 'Role', 'Status 2FA'],
            [[$user->id, $user->name, $user->email, $roles, $status]]
        );

        if (! $this->confirm("Yakin ingin mereset 2FA dan mencabut seluruh sesi aktif untuk {$user->email}?", false)) {
            $this->warn('Operasi dibatalkan.');

            return self::FAILURE;
        }

        $twoFactorService->clearTwoFactor($user);
        $sessionRevocation->revokeAllSessionsForUser($user);

        activity('rbac')
            ->performedOn($user)
            ->withProperties([
                'action' => 'two_factor_reset_cli',
                'target_user_id' => $user->id,
                'source' => 'artisan_cli',
            ])
            ->event('two_factor_reset_cli')
            ->log('Reset 2FA darurat melalui CLI untuk pengguna #'.$user->id);

        $this->info("2FA berhasil direset dan seluruh sesi aktif pengguna {$user->email} telah dicabut.");

        return self::SUCCESS;
    }
}
