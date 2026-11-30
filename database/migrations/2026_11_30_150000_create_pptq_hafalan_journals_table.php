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
        Schema::create('pptq_hafalan_journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->date('tanggal');
            $table->string('sesi', 30)->default('Pagi');
            $table->string('jenis', 30)->default('Ziyadah');
            $table->string('surah_mulai', 80)->nullable();
            $table->unsignedSmallInteger('ayat_mulai')->nullable();
            $table->string('surah_selesai', 80)->nullable();
            $table->unsignedSmallInteger('ayat_selesai')->nullable();
            $table->unsignedTinyInteger('juz')->nullable();
            $table->unsignedSmallInteger('jumlah_baris')->nullable();
            $table->decimal('jumlah_halaman', 5, 1)->nullable();
            $table->string('predikat', 30)->default('Lancar');
            $table->boolean('hadir')->default(true);
            $table->string('musyrif_name', 120)->nullable();
            $table->string('catatan', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tanggal', 'student_id']);
            $table->index(['student_id', 'tanggal']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pptq_hafalan_journals');
    }
};
