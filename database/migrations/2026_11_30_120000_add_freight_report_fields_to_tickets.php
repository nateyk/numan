<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('freight_report_ulid', 26)->nullable();
            $table->string('freight_report_reason', 32)->nullable();
            $table->unique(['user_id', 'freight_report_ulid'], 'tickets_user_freight_report_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropUnique('tickets_user_freight_report_unique');
            $table->dropColumn(['freight_report_ulid', 'freight_report_reason']);
        });
    }
};
