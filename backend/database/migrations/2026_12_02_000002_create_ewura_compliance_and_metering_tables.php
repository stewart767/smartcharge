<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('station_compliance_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('station_id')->constrained('agent_stations')->cascadeOnDelete();
            $table->string('document_type', 60);
            $table->string('document_number', 100)->nullable();
            $table->string('issuing_organization')->nullable();
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('file_path');
            $table->string('verification_status', 30)->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->boolean('is_mandatory')->default(true);
            $table->timestamps();

            $table->index(['station_id', 'document_type'], 'scd_station_type_idx');
            $table->index(['verification_status', 'expiry_date'], 'scd_status_expiry_idx');
        });

        Schema::create('station_inspections', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('station_id')->constrained('agent_stations')->cascadeOnDelete();
            $table->string('inspection_type', 40);
            $table->string('inspector_name');
            $table->string('inspector_license', 100)->nullable();
            $table->string('organization')->nullable();
            $table->date('scheduled_date')->nullable();
            $table->date('conducted_date')->nullable();
            $table->string('result', 30)->default('pending');
            $table->text('findings')->nullable();
            $table->string('report_file_path')->nullable();
            $table->date('next_inspection_due')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['station_id', 'result']);
        });

        Schema::create('workforce_qualifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('station_id')->nullable()->constrained('agent_stations')->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('person_name');
            $table->string('national_id', 60)->nullable();
            $table->string('role_title', 80);
            $table->string('qualification_type', 60);
            $table->string('certificate_number', 100);
            $table->string('issuing_body');
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('file_path')->nullable();
            $table->string('verification_status', 30)->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['station_id', 'verification_status'], 'wfq_station_status_idx');
            $table->index('expiry_date');
        });

        Schema::create('meter_devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('station_id')->constrained('agent_stations')->cascadeOnDelete();
            $table->foreignId('charging_port_id')->nullable()->constrained('charging_ports')->nullOnDelete();
            $table->foreignId('agent_box_id')->nullable()->constrained('agent_boxes')->nullOnDelete();
            $table->string('meter_serial', 80)->unique();
            $table->string('manufacturer');
            $table->string('model');
            $table->string('meter_type', 30)->default('AC');
            $table->string('accuracy_class', 20)->default('±1%');
            $table->decimal('tolerance_pct', 5, 2)->default(1.00);
            $table->date('installation_date')->nullable();
            $table->date('last_calibration_date')->nullable();
            $table->date('calibration_expiry_date')->nullable();
            $table->string('calibration_certificate_number', 100)->nullable();
            $table->string('calibration_certificate_path')->nullable();
            $table->date('last_inspection_date')->nullable();
            $table->string('status', 30)->default('active');
            $table->timestamps();

            $table->index(['station_id', 'status']);
            $table->index('calibration_expiry_date');
        });

        Schema::create('meter_calibrations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('meter_device_id')->constrained('meter_devices')->cascadeOnDelete();
            $table->date('calibration_date');
            $table->date('expiry_date');
            $table->string('certificate_number', 100);
            $table->string('accredited_lab');
            $table->decimal('measured_error_pct', 6, 3);
            $table->boolean('within_tolerance')->default(true);
            $table->string('file_path')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('meter_readings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('meter_device_id')->constrained('meter_devices')->cascadeOnDelete();
            $table->foreignId('charging_session_id')->nullable()->constrained('charging_sessions')->nullOnDelete();
            $table->foreignId('agent_box_id')->nullable()->constrained('agent_boxes')->nullOnDelete();
            $table->string('reading_type', 30);
            $table->decimal('energy_kwh', 14, 4);
            $table->decimal('power_kw', 10, 3)->nullable();
            $table->string('source', 40)->default('device_telemetry');
            $table->string('device_identity', 100)->nullable();
            $table->string('verification_status', 30)->default('verified');
            $table->string('anomaly_reason')->nullable();
            $table->foreignId('corrects_reading_id')->nullable()->constrained('meter_readings')->nullOnDelete();
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['meter_device_id', 'recorded_at']);
            $table->index(['charging_session_id', 'reading_type'], 'mr_session_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_readings');
        Schema::dropIfExists('meter_calibrations');
        Schema::dropIfExists('meter_devices');
        Schema::dropIfExists('workforce_qualifications');
        Schema::dropIfExists('station_inspections');
        Schema::dropIfExists('station_compliance_documents');
    }
};
