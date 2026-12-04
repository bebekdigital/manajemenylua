<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpp_ai_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_enabled')->default(true);
            $table->string('provider', 40)->default('gemini');
            $table->string('model', 120)->nullable();
            $table->text('api_key_encrypted')->nullable();
            $table->string('fallback_provider', 40)->nullable();
            $table->string('fallback_model', 120)->nullable();
            $table->text('fallback_api_key_encrypted')->nullable();
            $table->unsignedSmallInteger('daily_limit_per_user')->default(10);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('rpp_lesson_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('classroom_id')->nullable()->constrained('classrooms')->nullOnDelete();
            $table->string('unit', 120);
            $table->string('jenjang', 40)->nullable();
            $table->string('kelas', 80);
            $table->string('fase', 20)->nullable();
            $table->string('mapel', 150);
            $table->string('topik_materi', 255);
            $table->string('alokasi_waktu', 80)->default('2 JP (2 x 35 menit)');
            $table->string('model_pembelajaran', 120)->nullable();
            $table->string('guru_name', 150)->nullable();
            $table->text('capaian_pembelajaran')->nullable();
            $table->text('tujuan_pembelajaran');
            $table->string('profil_pelajar', 255)->nullable();
            $table->text('sarana_prasarana')->nullable();
            $table->text('pemahaman_bermakna')->nullable();
            $table->text('pertanyaan_pemantik')->nullable();
            $table->text('kegiatan_pendahuluan');
            $table->text('kegiatan_inti');
            $table->text('kegiatan_penutup');
            $table->text('asesmen');
            $table->text('lkpd_ringkas')->nullable();
            $table->text('refleksi_guru')->nullable();
            $table->boolean('generated_by_ai')->default(false);
            $table->string('ai_provider', 40)->nullable();
            $table->string('ai_model', 120)->nullable();
            $table->timestamps();

            $table->index(['unit', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('rpp_ai_usage_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('usage_date');
            $table->unsignedSmallInteger('count')->default(0);
            $table->string('last_provider', 40)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'usage_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rpp_ai_usage_logs');
        Schema::dropIfExists('rpp_lesson_plans');
        Schema::dropIfExists('rpp_ai_settings');
    }
};
