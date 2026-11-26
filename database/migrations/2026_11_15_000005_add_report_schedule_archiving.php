<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_schedules', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable()->index();
        });
        Schema::table('report_deliveries', function (Blueprint $table): void {
            $table->string('recipient_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('report_schedules', function (Blueprint $table): void {
            $table->dropIndex(['archived_at']);
            $table->dropColumn('archived_at');
        });
        Schema::table('report_deliveries', function (Blueprint $table): void {
            $table->dropColumn('recipient_email');
        });
    }
};
