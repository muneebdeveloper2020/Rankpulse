<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('combination_limit')->default(250);
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('owner');
            $table->timestamps();
            $table->unique(['organization_id', 'user_id']);
        });

        Schema::create('sites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('domain');
            $table->timestamps();
            $table->unique(['organization_id', 'domain']);
        });

        Schema::create('competitors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('domain');
            $table->timestamps();
            $table->unique(['site_id', 'domain']);
        });

        Schema::create('tracked_keywords', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('term', 700);
            $table->string('normalized_term', 700);
            $table->char('normalized_term_hash', 64);
            $table->string('search_engine')->default('google');
            $table->unsignedInteger('location_code');
            $table->string('country_code', 2);
            $table->string('language_code', 8);
            $table->string('device', 8);
            $table->unsignedTinyInteger('frequency_days')->default(1);
            $table->timestamp('next_check_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['site_id', 'normalized_term_hash', 'search_engine', 'location_code', 'language_code', 'device'], 'tracked_combo_unique');
            $table->index(['active', 'next_check_at']);
        });

        Schema::create('ranking_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tracked_keyword_id')->constrained()->cascadeOnDelete();
            $table->date('check_date');
            $table->string('status', 24)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedSmallInteger('depth')->default(20);
            $table->string('provider_task_id')->nullable()->unique();
            $table->string('provider_status')->nullable();
            $table->text('error_message')->nullable();
            $table->decimal('cost_usd', 12, 6)->default(0);
            $table->json('serp_evidence')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['tracked_keyword_id', 'check_date']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('ranking_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ranking_check_id')->constrained()->cascadeOnDelete();
            $table->string('domain');
            $table->string('kind', 12);
            $table->unsignedSmallInteger('position')->nullable();
            $table->text('ranking_url')->nullable();
            $table->string('status', 24);
            $table->timestamps();
            $table->unique(['ranking_check_id', 'domain']);
        });

        Schema::create('report_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_email');
            $table->string('frequency', 12);
            $table->boolean('active')->default(true);
            $table->timestamp('next_send_at');
            $table->timestamps();
        });

        Schema::create('report_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_schedule_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'report_deliveries', 'report_schedules', 'ranking_results', 'ranking_checks', 'tracked_keywords', 'competitors', 'sites', 'memberships', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
