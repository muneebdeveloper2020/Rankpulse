<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_grid_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $identifier = $table->string('profile_id');
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'])) {
                $identifier->collation('utf8mb4_bin');
            }
            $table->string('target');
            $table->string('market', 100);
            $table->decimal('lat', 10, 6);
            $table->decimal('lng', 10, 6);
            $table->string('language', 8);
            $table->json('keywords');
            $table->timestamps();
            $table->unique(['site_id', 'profile_id']);
        });
        Schema::table('local_grids', fn (Blueprint $table) => $table->boolean('workbook')->default(false));
    }

    public function down(): void
    {
        Schema::table('local_grids', fn (Blueprint $table) => $table->dropColumn('workbook'));
        Schema::dropIfExists('local_grid_profiles');
    }
};
