<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ranking_checks', function (Blueprint $table): void {
            $table->json('serp_features')->nullable()->after('serp_evidence');
        });
    }

    public function down(): void
    {
        Schema::table('ranking_checks', function (Blueprint $table): void {
            $table->dropColumn('serp_features');
        });
    }
};
