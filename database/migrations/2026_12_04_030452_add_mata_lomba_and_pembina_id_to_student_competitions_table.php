<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_competitions', function (Blueprint $table) {
            $table->string('mata_lomba', 150)->nullable()->after('nama_lomba');
            $table->foreignId('pembina_id')->nullable()->after('penyelenggara')->constrained('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_competitions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pembina_id');
            $table->dropColumn('mata_lomba');
        });
    }
};
