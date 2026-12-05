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
        if (Schema::hasTable('rpp_ai_settings') && ! Schema::hasColumn('rpp_ai_settings', 'image_enabled')) {
            Schema::table('rpp_ai_settings', function (Blueprint $table): void {
                $table->boolean('image_enabled')->default(false)->after('daily_limit_per_user');
                $table->string('image_provider', 40)->default('cloudflare')->after('image_enabled');
                $table->string('image_model', 120)->default('@cf/black-forest-labs/flux-1-schnell')->after('image_provider');
                $table->string('cf_account_id', 120)->nullable()->after('image_model');
                $table->text('cf_api_token_encrypted')->nullable()->after('cf_account_id');
                $table->unsignedSmallInteger('image_daily_limit_per_user')->default(5)->after('cf_api_token_encrypted');
            });
        }

        if (Schema::hasTable('rpp_ai_usage_logs') && ! Schema::hasColumn('rpp_ai_usage_logs', 'image_count')) {
            Schema::table('rpp_ai_usage_logs', function (Blueprint $table): void {
                $table->unsignedSmallInteger('image_count')->default(0)->after('count');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('rpp_ai_settings') && Schema::hasColumn('rpp_ai_settings', 'image_enabled')) {
            Schema::table('rpp_ai_settings', function (Blueprint $table): void {
                $table->dropColumn([
                    'image_enabled',
                    'image_provider',
                    'image_model',
                    'cf_account_id',
                    'cf_api_token_encrypted',
                    'image_daily_limit_per_user',
                ]);
            });
        }

        if (Schema::hasTable('rpp_ai_usage_logs') && Schema::hasColumn('rpp_ai_usage_logs', 'image_count')) {
            Schema::table('rpp_ai_usage_logs', function (Blueprint $table): void {
                $table->dropColumn('image_count');
            });
        }
    }
};
