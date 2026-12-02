<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('channel')->nullable()->after('email');
            $table->string('template')->nullable()->after('channel');
            $table->foreignId('actor_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable()->after('payload');
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropForeign(['actor_id']);
            $table->dropColumn(['channel', 'template', 'actor_id', 'sent_at']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
