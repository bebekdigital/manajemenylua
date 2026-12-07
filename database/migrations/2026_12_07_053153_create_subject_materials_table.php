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
        Schema::create('subject_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('grade_level', 20);
            $table->unsignedSmallInteger('chapter_number')->default(1);
            $table->string('topic', 255);
            $table->text('subtopics')->nullable();
            $table->string('source', 60)->default('manual');
            $table->timestamps();

            $table->index(['subject_id', 'grade_level', 'chapter_number'], 'subj_mat_grade_chapter_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subject_materials');
    }
};
