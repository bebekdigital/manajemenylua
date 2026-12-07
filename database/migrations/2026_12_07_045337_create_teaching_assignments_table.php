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
        Schema::create('teaching_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('unit', 120)->index();
            $table->foreignId('classroom_id')->constrained('classrooms')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->string('subject_name', 150);
            $table->unsignedSmallInteger('jp')->default(1);
            $table->string('no_sk', 120)->nullable();
            $table->date('tanggal_sk')->nullable();
            $table->date('tmt');
            $table->date('tst');
            $table->timestamps();

            $table->index(['academic_year_id', 'unit', 'classroom_id'], 'ta_unit_classroom_idx');
            $table->index(['employee_id', 'academic_year_id'], 'emp_ta_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teaching_assignments');
    }
};
