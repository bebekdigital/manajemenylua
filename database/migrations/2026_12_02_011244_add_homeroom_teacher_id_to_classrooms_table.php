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
        if (! Schema::hasColumn('classrooms', 'homeroom_teacher_id')) {
            Schema::table('classrooms', function (Blueprint $table): void {
                $table->foreignId('homeroom_teacher_id')
                    ->nullable()
                    ->after('capacity')
                    ->constrained('employees')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('classrooms', 'homeroom_teacher_id')) {
            Schema::table('classrooms', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('homeroom_teacher_id');
            });
        }
    }
};
