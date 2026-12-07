<?php

use App\Models\SchoolUnit;
use App\Models\Subject;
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
        Schema::create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('unit', 120)->index();
            $table->string('name', 150);
            $table->string('category', 60)->default('Wajib');
            $table->unsignedSmallInteger('jp_per_week')->default(2);
            $table->unsignedSmallInteger('minutes_per_jp')->default(40);
            $table->unsignedInteger('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['unit', 'name']);
        });

        // Isi otomatis mapel referensi SMP untuk unit SMP yang sudah terdaftar
        if (Schema::hasTable('school_units')) {
            $hasLevels = Schema::hasTable('school_levels') && Schema::hasTable('school_level_unit');
            $units = $hasLevels
                ? SchoolUnit::with('levels')->get()
                : SchoolUnit::all();

            foreach ($units as $unit) {
                if (Subject::isPesantrenUnitName($unit->name)) {
                    continue;
                }

                $levels = $hasLevels && $unit->relationLoaded('levels')
                    ? $unit->levels->pluck('name')->values()->all()
                    : [];

                if (Subject::isSmpUnit($unit->name, $levels)) {
                    Subject::seedDefaultSmpForUnit($unit->name);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
