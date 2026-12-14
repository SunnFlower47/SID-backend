<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * This is the main entry point for resetting the system to a clean initial state.
     */
    public function run(): void
    {
        $this->call([
            // 1. Roles, Permissions, and Admin Users
            RolesAndPermissionsSeeder::class,

            // 2. Global Village Information (Settings)
            DesaSettingsSeeder::class,

            // 4. Struktur Desa (Pejabat Desa)
            StrukturDesaSeeder::class,

            // 5. Master Jenis Surat (Layanan Surat)
            SuratTypeSeeder::class,

            // 6. Master Wilayah (RT/RW/Dusun dasar)
            WilayahSeeder::class,
        ]);

        // 7. Simulation & Demo Data (HANYA UNTUK LOCAL / TESTING)
        if (app()->environment(['local', 'testing'])) {
            $this->call([
                BeritaSeeder::class,
                TestimoniSeeder::class,
                PendudukSeeder::class,
            ]);
            $this->command?->info('Dummy data seeded for local/testing development.');
        } else {
            $this->command?->warn('Non-local environment detected: simulation users & dummy data skipped.');
        }

        $this->command?->info('Database Seeding Completed Successfully!');
    }
}
