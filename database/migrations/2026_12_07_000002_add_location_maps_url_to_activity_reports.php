<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_reports', function (Blueprint $table): void {
            $table->string('location_maps_url', 1000)->nullable()->after('location_address');
        });
    }

    public function down(): void
    {
        Schema::table('activity_reports', function (Blueprint $table): void {
            $table->dropColumn('location_maps_url');
        });
    }
};