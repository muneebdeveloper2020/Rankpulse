<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->boolean('rank_alerts_enabled')->default(true);
            $table->unsignedSmallInteger('rank_drop_threshold')->default(3);
        });

        Schema::create('rank_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tracked_keyword_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ranking_check_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24);
            $table->unsignedSmallInteger('previous_position')->nullable();
            $table->unsignedSmallInteger('current_position')->nullable();
            $table->text('previous_url')->nullable();
            $table->text('current_url')->nullable();
            $table->timestamps();
            $table->unique(['ranking_check_id', 'type']);
            $table->index(['site_id', 'created_at']);
        });

        Schema::create('rank_alert_email_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('digest_date');
            $table->string('status', 16);
            $table->timestamp('period_end');
            $table->timestamp('sent_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'digest_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rank_alert_email_deliveries');
        Schema::dropIfExists('rank_alerts');
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn(['rank_alerts_enabled', 'rank_drop_threshold']));
    }
};
