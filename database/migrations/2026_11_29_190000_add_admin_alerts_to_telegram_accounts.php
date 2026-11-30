<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_accounts', function (Blueprint $table): void {
            $table->string('telegram_username', 32)->nullable();
            $table->string('admin_alerts_mode', 16)->nullable();
            $table->string('admin_alerts_nonce', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('telegram_accounts', function (Blueprint $table): void {
            $table->dropColumn(['telegram_username', 'admin_alerts_mode', 'admin_alerts_nonce']);
        });
    }
};
