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
        Schema::create('user_notification_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('notifiable_type', 32);
            $table->unsignedBigInteger('notifiable_id');
            $table->timestamp('read_at');
            $table->timestamps();

            $table->unique(['user_id', 'notifiable_type', 'notifiable_id'], 'user_notif_reads_unique');
            $table->index(['user_id', 'notifiable_type'], 'user_notif_reads_user_type_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_notification_reads');
    }
};
