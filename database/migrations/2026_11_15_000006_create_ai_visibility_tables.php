<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('platform', 16);
            $table->string('country_code', 2);
            $table->unsignedInteger('location_code');
            $table->string('name');
            $table->timestamps();
            $table->unique(['platform', 'country_code']);
        });
        Schema::create('ai_languages', function (Blueprint $table): void {
            $table->id();
            $table->string('platform', 16);
            $table->string('language_code', 8);
            $table->string('name');
            $table->timestamps();
            $table->unique(['platform', 'language_code']);
        });
        Schema::create('ai_prompts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('prompt', 2000);
            $table->char('prompt_hash', 64);
            $table->string('brand_name', 120);
            $table->json('brand_aliases')->nullable();
            $table->string('platform', 16);
            $table->unsignedInteger('location_code');
            $table->string('country_code', 2);
            $table->string('language_code', 8);
            $table->unsignedTinyInteger('frequency_days')->default(7);
            $table->boolean('active')->default(true);
            $table->timestamp('next_check_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'prompt_hash', 'platform', 'location_code', 'language_code'], 'ai_prompt_combo_unique');
            $table->index(['active', 'next_check_at']);
        });
        Schema::create('ai_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_prompt_id')->constrained()->cascadeOnDelete();
            $table->date('check_date');
            $table->string('status', 24)->default('submitting');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('provider_task_id')->nullable()->unique();
            $table->string('provider_status')->nullable();
            $table->text('error_message')->nullable();
            $table->decimal('cost_usd', 12, 6)->default(0);
            $table->boolean('brand_mentioned')->nullable();
            $table->boolean('site_cited')->nullable();
            $table->unsignedSmallInteger('citation_count')->nullable();
            $table->unsignedSmallInteger('source_count')->nullable();
            $table->longText('answer_text')->nullable();
            $table->json('evidence')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['ai_prompt_id', 'check_date']);
            $table->index(['status', 'created_at']);
        });
        Schema::create('ai_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_check_id')->constrained()->cascadeOnDelete();
            $table->string('domain');
            $table->text('url');
            $table->string('title')->nullable();
            $table->boolean('is_own_domain')->default(false);
            $table->timestamps();
            $table->index(['ai_check_id', 'domain']);
        });
        Schema::create('ai_daily_budgets', function (Blueprint $table): void {
            $table->date('date')->primary();
            $table->unsignedInteger('reserved_tasks')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ai_daily_budgets', 'ai_sources', 'ai_checks', 'ai_prompts', 'ai_languages', 'ai_locations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
