<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('classroom_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['classroom_id', 'student_id']);
            $table->index(['academic_year_id', 'student_id']);
        });

        if (Schema::hasTable('student_academic_records')) {
            $now = now();
            $records = DB::table('student_academic_records')
                ->whereNotNull('classroom_id')
                ->whereNotNull('student_id')
                ->whereNotNull('academic_year_id')
                ->get(['classroom_id', 'student_id', 'academic_year_id']);

            foreach ($records as $rec) {
                DB::table('classroom_student')->insertOrIgnore([
                    'classroom_id' => $rec->classroom_id,
                    'student_id' => $rec->student_id,
                    'academic_year_id' => $rec->academic_year_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('classroom_student');
    }
};
