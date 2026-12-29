<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_grid_usage', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('used')->default(0);
        });
        Schema::create('local_grids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('keyword', 200);
            $table->string('market', 100);
            $table->string('channel', 10);
            $table->string('language', 8);
            $table->decimal('lat', 10, 6);
            $table->decimal('lng', 10, 6);
            $table->unsignedSmallInteger('spacing');
            $table->unsignedTinyInteger('size');
            $table->string('target');
            $table->string('source', 16);
            $table->json('points');
            $table->timestamps();
            $table->index(['site_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_grids');
        Schema::dropIfExists('local_grid_usage');
    }
};
