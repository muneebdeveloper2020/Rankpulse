<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serp_locations', function (Blueprint $table): void {
            $table->unsignedInteger('location_code')->primary();
            $table->string('country_code', 2)->index();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('serp_languages', function (Blueprint $table): void {
            $table->string('language_code', 8)->primary();
            $table->string('name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serp_languages');
        Schema::dropIfExists('serp_locations');
    }
};
