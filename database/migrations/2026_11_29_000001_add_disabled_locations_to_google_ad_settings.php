<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive only: one nullable column. Null means every ad area is on, as before.
     */
    public function up(): void
    {
        Schema::table('google_ad_settings', function (Blueprint $table) {
            // AdLocation values an administrator has switched off.
            $table->json('disabled_locations')->nullable();
        });
    }

    /**
     * Reverse the migration: only the column added above.
     */
    public function down(): void
    {
        Schema::table('google_ad_settings', function (Blueprint $table) {
            $table->dropColumn('disabled_locations');
        });
    }
};
