<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $usersInSeveralWorkspaces = DB::table('memberships')->select('user_id')->groupBy('user_id')->havingRaw('count(*) > 1')->pluck('user_id');
        if ($usersInSeveralWorkspaces->isNotEmpty()) {
            throw new RuntimeException('Each user may belong to one workspace in this release. Remove the extra memberships for user id(s) '.$usersInSeveralWorkspaces->implode(', ').' and run the migration again.');
        }

        Schema::table('memberships', function (Blueprint $table): void {
            $table->string('project_access', 12)->default('all');
            $table->unique('user_id');
        });

        Schema::create('membership_sites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['membership_id', 'site_id']);
        });

        Schema::create('invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('email');
            $table->string('role', 16);
            $table->string('project_access', 12)->default('all');
            $table->char('token_hash', 64)->unique();
            // Not a timestamp: MySQL and MariaDB can reset a required timestamp to the current time whenever the row changes.
            $table->dateTime('expires_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'email']);
        });

        Schema::create('invitation_sites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['invitation_id', 'site_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitation_sites');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('membership_sites');
        Schema::table('memberships', function (Blueprint $table): void {
            // MySQL needs another index on user_id before the unique one backing its foreign key can go.
            $table->index('user_id');
            $table->dropUnique(['user_id']);
            $table->dropColumn('project_access');
        });
    }
};
