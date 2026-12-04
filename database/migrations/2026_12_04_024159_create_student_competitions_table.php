<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_competitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('unit', 120);
            $table->string('nama_lomba', 180);
            $table->string('penyelenggara', 150)->nullable();
            $table->date('tanggal_mulai')->nullable();
            $table->date('tanggal_selesai')->nullable();
            $table->boolean('is_berjenjang')->default(false);
            $table->string('tingkat', 60);
            $table->string('kategori', 60);
            $table->string('lokasi', 150)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit', 'kategori']);
            $table->index(['academic_year_id', 'unit']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_competitions');
    }
};
