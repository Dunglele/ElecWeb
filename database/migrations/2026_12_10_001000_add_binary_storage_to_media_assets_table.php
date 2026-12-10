<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('media_assets') || Schema::hasColumn('media_assets', 'binary_data')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE media_assets ADD COLUMN binary_data LONGBLOB NULL AFTER metadata_json');
        } else {
            Schema::table('media_assets', function (Blueprint $table): void {
                $table->binary('binary_data')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('media_assets') || ! Schema::hasColumn('media_assets', 'binary_data')) {
            return;
        }

        Schema::table('media_assets', function (Blueprint $table): void {
            $table->dropColumn('binary_data');
        });
    }
};
