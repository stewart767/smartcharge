<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_boxes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('serial_number', 80)->unique();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('agent_stations')->nullOnDelete();
            $table->string('hardware_model', 80)->default('SC-BOX-V1');
            $table->string('firmware_version', 40)->nullable();
            $table->string('protocol_version', 30)->default('mqtt-v1');
            $table->string('online_status', 20)->default('offline')->index(); // online, offline, maintenance
            $table->string('charging_status', 20)->default('idle')->index(); // idle, charging, fault, locked
            $table->string('battery_status', 40)->nullable();
            $table->timestamp('last_communication_at')->nullable()->index();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('qr_code_payload', 120)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('device_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_box_id')->unique()->constrained('agent_boxes')->cascadeOnDelete();
            $table->string('device_key', 80)->unique();
            $table->string('secret_hash');
            $table->string('mqtt_client_id', 100)->nullable()->unique();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('last_authenticated_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('device_telemetry', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->cascadeOnDelete();
            $table->decimal('voltage', 8, 2)->default(0);
            $table->decimal('current', 8, 2)->default(0);
            $table->decimal('power_kw', 10, 4)->default(0);
            $table->decimal('energy_kwh', 12, 4)->default(0);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->decimal('temperature_c', 6, 2)->nullable();
            $table->string('charging_status', 20)->default('idle');
            $table->json('raw_payload')->nullable();
            $table->timestamp('recorded_at')->index();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['agent_box_id', 'recorded_at']);
        });

        Schema::create('device_commands', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->cascadeOnDelete();
            $table->string('command_type', 40)->index(); // start_charging, stop_charging, lock, unlock, status_request
            $table->json('payload')->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending, dispatched, acknowledged, failed, expired
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });

        Schema::create('device_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->cascadeOnDelete();
            $table->string('event_type', 50)->index();
            $table->string('severity', 20)->default('info')->index(); // info, warning, critical
            $table->string('message');
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_events');
        Schema::dropIfExists('device_commands');
        Schema::dropIfExists('device_telemetry');
        Schema::dropIfExists('device_credentials');
        Schema::dropIfExists('agent_boxes');
    }
};
