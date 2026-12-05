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
        if (Schema::hasTable('rpp_ai_settings') && ! Schema::hasColumn('rpp_ai_settings', 'pixabay_api_key_encrypted')) {
            Schema::table('rpp_ai_settings', function (Blueprint $table): void {
                $table->text('pixabay_api_key_encrypted')->nullable()->after('cf_api_token_encrypted');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('rpp_ai_settings') && Schema::hasColumn('rpp_ai_settings', 'pixabay_api_key_encrypted')) {
            Schema::table('rpp_ai_settings', function (Blueprint $table): void {
                $table->dropColumn('pixabay_api_key_encrypted');
            });
        }
    }
};
