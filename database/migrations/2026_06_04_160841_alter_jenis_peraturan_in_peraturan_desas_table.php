<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Ubah jenis_peraturan dari enum menjadi varchar agar lebih fleksibel
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE peraturan_desas MODIFY jenis_peraturan VARCHAR(255) NOT NULL DEFAULT 'Peraturan Desa'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert ke enum aslinya jika rollback
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE peraturan_desas MODIFY jenis_peraturan ENUM('APBDes', 'Perubahan APBDes', 'Lpj APBDes', 'Lainnya') NOT NULL DEFAULT 'APBDes'");
        }
    }
};
