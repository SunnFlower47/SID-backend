<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('surat_pengajuans', function (Blueprint $table) {
            $table->string('file_lampiran')->nullable()->after('data_tambahan');
            $table->timestamp('processed_at')->nullable()->after('admin_id');
        });

        // Update data
        DB::table('surat_pengajuans')->where('status', 'approved')->update(['status' => 'diproses']);
        DB::table('surat_pengajuans')->where('status', 'completed')->update(['status' => 'selesai']);
        DB::table('surat_pengajuans')->where('status', 'rejected')->update(['status' => 'ditolak']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE surat_pengajuans MODIFY COLUMN status ENUM('pending', 'approved', 'rejected', 'completed', 'diproses', 'selesai', 'ditolak') DEFAULT 'pending'");
            DB::statement("ALTER TABLE surat_pengajuans MODIFY COLUMN status ENUM('pending', 'diproses', 'selesai', 'ditolak') DEFAULT 'pending'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('surat_pengajuans', function (Blueprint $table) {
            $table->dropColumn(['file_lampiran', 'processed_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE surat_pengajuans MODIFY COLUMN status ENUM('pending', 'approved', 'rejected', 'completed') DEFAULT 'pending'");
        }
    }
};
