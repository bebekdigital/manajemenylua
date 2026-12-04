<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_competition_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained('student_competitions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('cabang_lomba', 150)->nullable();
            $table->boolean('is_winner')->default(false);
            $table->string('peringkat', 80)->nullable();
            $table->string('catatan', 255)->nullable();
            $table->timestamps();

            $table->index(['competition_id', 'student_id']);
            $table->index(['competition_id', 'is_winner']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_competition_participants');
    }
};
