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
        Schema::create('agendas', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('category', 80)->default('Rapat');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_full_day')->default(false);
            $table->string('time_start', 10)->nullable();
            $table->string('time_end', 10)->nullable();
            $table->string('time_label', 80)->nullable();
            $table->string('location')->nullable();
            $table->string('organizer')->nullable();
            $table->string('attendees')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();

            $table->index(['start_date', 'end_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agendas');
    }
};
