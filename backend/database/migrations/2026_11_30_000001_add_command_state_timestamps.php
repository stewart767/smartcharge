<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_commands', function (Blueprint $table) {
            $table->timestamp('executing_at')->nullable()->after('acknowledged_at');
            $table->timestamp('completed_at')->nullable()->after('executing_at');
            $table->timestamp('timed_out_at')->nullable()->after('completed_at');
            $table->timestamp('cancelled_at')->nullable()->after('timed_out_at');
        });
    }

    public function down(): void
    {
        Schema::table('device_commands', function (Blueprint $table) {
            $table->dropColumn(['executing_at', 'completed_at', 'timed_out_at', 'cancelled_at']);
        });
    }
};
