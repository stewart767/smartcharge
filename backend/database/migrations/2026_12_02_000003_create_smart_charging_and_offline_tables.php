<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_boxes', function (Blueprint $table) {
            $table->boolean('supports_power_control')->default(false)->after('protocol_version');
            $table->boolean('supports_offline_mode')->default(false)->after('supports_power_control');
            $table->string('safety_status', 30)->default('safe')->after('charging_status');
            $table->decimal('current_power_limit_kw', 10, 2)->nullable()->after('safety_status');
        });

        Schema::table('charging_sessions', function (Blueprint $table) {
            $table->foreignId('charging_port_id')->nullable()->after('agent_box_id')->constrained('charging_ports')->nullOnDelete();
            $table->foreignId('meter_device_id')->nullable()->after('charging_port_id')->constrained('meter_devices')->nullOnDelete();
            $table->decimal('initial_meter_kwh', 14, 4)->nullable()->after('actual_energy_kwh');
            $table->decimal('final_meter_kwh', 14, 4)->nullable()->after('initial_meter_kwh');
            $table->foreignId('stopped_by_user_id')->nullable()->after('ended_at')->constrained('users')->nullOnDelete();
            $table->string('stop_reason', 100)->nullable()->after('stopped_by_user_id');
        });

        Schema::create('smart_charging_schedules', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('station_id')->constrained('agent_stations')->cascadeOnDelete();
            $table->foreignId('charging_port_id')->nullable()->constrained('charging_ports')->nullOnDelete();
            $table->string('name', 120);
            $table->string('start_time', 8);
            $table->string('end_time', 8);
            $table->json('days_of_week')->nullable();
            $table->decimal('max_power_kw', 10, 2);
            $table->decimal('tariff_multiplier', 5, 2)->default(1.00);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['station_id', 'is_active']);
        });

        Schema::create('power_control_commands', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->cascadeOnDelete();
            $table->foreignId('charging_port_id')->nullable()->constrained('charging_ports')->nullOnDelete();
            $table->foreignId('device_command_id')->nullable()->constrained('device_commands')->nullOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('command_type', 40);
            $table->json('requested_value')->nullable();
            $table->json('previous_value')->nullable();
            $table->string('execution_result', 40)->default('pending');
            $table->json('device_acknowledgement')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->index(['agent_box_id', 'command_type']);
        });

        Schema::create('offline_session_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->cascadeOnDelete();
            $table->foreignId('charging_port_id')->nullable()->constrained('charging_ports')->nullOnDelete();
            $table->foreignId('charging_session_id')->nullable()->constrained('charging_sessions')->nullOnDelete();
            $table->string('local_event_id', 120)->unique();
            $table->string('event_type', 30);
            $table->decimal('energy_kwh', 14, 4)->default(0);
            $table->decimal('meter_start_kwh', 14, 4)->nullable();
            $table->decimal('meter_end_kwh', 14, 4)->nullable();
            $table->string('signature')->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->timestamp('occurred_at');
            $table->timestamp('synced_at')->nullable();
            $table->string('reconciliation_status', 30)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['agent_box_id', 'reconciliation_status'], 'ose_box_recon_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_session_events');
        Schema::dropIfExists('power_control_commands');
        Schema::dropIfExists('smart_charging_schedules');

        Schema::table('charging_sessions', function (Blueprint $table) {
            $table->dropForeign(['charging_port_id']);
            $table->dropForeign(['meter_device_id']);
            $table->dropForeign(['stopped_by_user_id']);
            $table->dropColumn([
                'charging_port_id',
                'meter_device_id',
                'initial_meter_kwh',
                'final_meter_kwh',
                'stopped_by_user_id',
                'stop_reason',
            ]);
        });

        Schema::table('agent_boxes', function (Blueprint $table) {
            $table->dropColumn([
                'supports_power_control',
                'supports_offline_mode',
                'safety_status',
                'current_power_limit_kw',
            ]);
        });
    }
};
