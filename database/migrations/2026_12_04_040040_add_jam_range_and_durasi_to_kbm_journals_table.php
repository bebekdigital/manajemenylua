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
        Schema::table('kbm_journals', function (Blueprint $table) {
            $table->unsignedTinyInteger('jam_mulai')->nullable()->after('jam_ke');
            $table->unsignedTinyInteger('jam_selesai')->nullable()->after('jam_mulai');
            $table->unsignedTinyInteger('durasi_jp')->nullable()->after('jam_selesai');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('kbm_journals', function (Blueprint $table) {
            $table->dropColumn(['jam_mulai', 'jam_selesai', 'durasi_jp']);
        });
    }
};
