<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batteries', function (Blueprint $table) {
            $table->string('manufacturer')->nullable()->after('serial_number');
            $table->string('chemistry', 30)->default('LFP')->after('manufacturer');
            $table->decimal('rated_voltage_v', 8, 2)->nullable()->after('capacity_kwh');
            $table->decimal('max_charge_current_a', 8, 2)->nullable()->after('rated_voltage_v');
            $table->decimal('max_discharge_current_a', 8, 2)->nullable()->after('max_charge_current_a');
            $table->decimal('temperature_c', 6, 2)->nullable()->after('health_pct');
            $table->unsignedInteger('cycle_count')->default(0)->after('temperature_c');
            $table->date('installation_date')->nullable()->after('cycle_count');
            $table->date('warranty_expiry_date')->nullable()->after('installation_date');
            $table->string('bms_identity', 100)->nullable()->after('warranty_expiry_date');
            $table->string('safety_state', 30)->default('available')->after('status');
            $table->text('quarantine_reason')->nullable()->after('safety_state');

            $table->index('safety_state');
        });

        Schema::table('battery_swaps', function (Blueprint $table) {
            $table->foreignId('station_id')->nullable()->after('agent_id')->constrained('agent_stations')->nullOnDelete();
            $table->decimal('issued_soc_pct', 5, 2)->nullable()->after('amount_tzs');
            $table->decimal('issued_soh_pct', 5, 2)->nullable()->after('issued_soc_pct');
            $table->decimal('returned_soc_pct', 5, 2)->nullable()->after('issued_soh_pct');
            $table->decimal('returned_soh_pct', 5, 2)->nullable()->after('returned_soc_pct');
            $table->text('issued_condition_notes')->nullable()->after('returned_soh_pct');
            $table->text('returned_condition_notes')->nullable()->after('issued_condition_notes');
        });

        Schema::create('battery_telemetry_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battery_id')->constrained('batteries')->cascadeOnDelete();
            $table->foreignId('agent_box_id')->nullable()->constrained('agent_boxes')->nullOnDelete();
            $table->decimal('pack_voltage_v', 8, 3)->nullable();
            $table->decimal('min_cell_voltage_v', 6, 3)->nullable();
            $table->decimal('max_cell_voltage_v', 6, 3)->nullable();
            $table->decimal('current_a', 8, 2)->nullable();
            $table->decimal('temperature_c', 6, 2)->nullable();
            $table->decimal('soc_pct', 5, 2)->nullable();
            $table->decimal('soh_pct', 5, 2)->nullable();
            $table->unsignedInteger('cycle_count')->nullable();
            $table->json('fault_codes')->nullable();
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['battery_id', 'recorded_at']);
        });

        Schema::create('battery_incidents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('battery_id')->constrained('batteries')->cascadeOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('agent_stations')->nullOnDelete();
            $table->foreignId('agent_box_id')->nullable()->constrained('agent_boxes')->nullOnDelete();
            $table->string('incident_type', 40);
            $table->string('severity', 20)->default('high');
            $table->text('description');
            $table->boolean('equipment_locked_out')->default(false);
            $table->json('telemetry_snapshot')->nullable();
            $table->string('status', 30)->default('open');
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cleared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cleared_at')->nullable();
            $table->text('clearance_notes')->nullable();
            $table->timestamps();

            $table->index(['battery_id', 'status']);
            $table->index(['severity', 'status']);
        });

        Schema::create('fire_safety_inspections', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('station_id')->constrained('agent_stations')->cascadeOnDelete();
            $table->boolean('has_fire_detection')->default(false);
            $table->boolean('has_fire_suppression')->default(false);
            $table->boolean('has_ventilation')->default(false);
            $table->boolean('separation_distance_compliant')->default(false);
            $table->boolean('emergency_procedures_posted')->default(false);
            $table->boolean('staff_trained')->default(false);
            $table->string('inspector_name');
            $table->date('inspected_at');
            $table->date('next_due_at')->nullable();
            $table->string('status', 30)->default('passed');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('recycling_companies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('license_number', 100)->unique();
            $table->string('nemc_registration', 100)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('recycling_contracts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('station_id')->constrained('agent_stations')->cascadeOnDelete();
            $table->foreignId('recycling_company_id')->constrained('recycling_companies')->cascadeOnDelete();
            $table->string('contract_number', 100)->unique();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('file_path')->nullable();
            $table->string('verification_status', 30)->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['station_id', 'verification_status'], 'rc_station_status_idx');
        });

        Schema::create('battery_disposals', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('battery_id')->constrained('batteries')->cascadeOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('agent_stations')->nullOnDelete();
            $table->foreignId('recycling_company_id')->constrained('recycling_companies')->cascadeOnDelete();
            $table->foreignId('recycling_contract_id')->nullable()->constrained('recycling_contracts')->nullOnDelete();
            $table->string('collection_location');
            $table->string('transport_manifest_number', 100)->nullable();
            $table->string('disposal_certificate_number', 100)->nullable();
            $table->string('disposal_certificate_path')->nullable();
            $table->date('disposed_at')->nullable();
            $table->string('status', 30)->default('eligible');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('battery_disposals');
        Schema::dropIfExists('recycling_contracts');
        Schema::dropIfExists('recycling_companies');
        Schema::dropIfExists('fire_safety_inspections');
        Schema::dropIfExists('battery_incidents');
        Schema::dropIfExists('battery_telemetry_logs');

        Schema::table('battery_swaps', function (Blueprint $table) {
            $table->dropForeign(['station_id']);
            $table->dropColumn([
                'station_id',
                'issued_soc_pct',
                'issued_soh_pct',
                'returned_soc_pct',
                'returned_soh_pct',
                'issued_condition_notes',
                'returned_condition_notes',
            ]);
        });

        Schema::table('batteries', function (Blueprint $table) {
            $table->dropIndex(['safety_state']);
            $table->dropColumn([
                'manufacturer',
                'chemistry',
                'rated_voltage_v',
                'max_charge_current_a',
                'max_discharge_current_a',
                'temperature_c',
                'cycle_count',
                'installation_date',
                'warranty_expiry_date',
                'bms_identity',
                'safety_state',
                'quarantine_reason',
            ]);
        });
    }
};
