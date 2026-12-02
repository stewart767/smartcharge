<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_stations', function (Blueprint $table) {
            $table->string('station_owner')->nullable()->after('name');
            $table->string('cpo_name')->nullable()->after('station_owner');
            $table->string('emsp_name')->nullable()->after('cpo_name');
            $table->string('station_category', 40)->default('public_charging')->after('emsp_name');
            $table->boolean('is_public')->default(true)->after('station_category');
            $table->string('operational_status', 30)->default('operational')->after('is_public');
            $table->string('compliance_status', 40)->default('draft')->after('operational_status');
            $table->foreignId('compliance_approved_by')->nullable()->after('compliance_status')->constrained('users')->nullOnDelete();
            $table->timestamp('compliance_approved_at')->nullable()->after('compliance_approved_by');
            $table->text('compliance_notes')->nullable()->after('compliance_approved_at');
            $table->string('safety_status', 30)->default('safe')->after('compliance_notes');
            $table->date('installation_date')->nullable()->after('safety_status');
            $table->json('operating_hours')->nullable()->after('installation_date');
            $table->decimal('max_power_kw', 10, 2)->nullable()->after('operating_hours');
            $table->decimal('max_station_load_kw', 10, 2)->nullable()->after('max_power_kw');
            $table->json('electricity_supply_info')->nullable()->after('max_station_load_kw');
            $table->json('transformer_info')->nullable()->after('electricity_supply_info');
            $table->string('dno_name')->nullable()->after('transformer_info');
            $table->json('fire_protection_info')->nullable()->after('dno_name');
            $table->json('accessibility_info')->nullable()->after('fire_protection_info');
            $table->string('contact_phone', 30)->nullable()->after('accessibility_info');
            $table->string('contact_email')->nullable()->after('contact_phone');
            $table->boolean('supports_standard_charging')->default(true)->after('contact_email');
            $table->boolean('supports_premium_charging')->default(true)->after('supports_standard_charging');
            $table->boolean('supports_battery_swap')->default(false)->after('supports_premium_charging');

            $table->index(['compliance_status', 'operational_status']);
            $table->index(['region', 'is_active']);
        });

        Schema::create('charging_ports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('station_id')->constrained('agent_stations')->cascadeOnDelete();
            $table->foreignId('agent_box_id')->nullable()->constrained('agent_boxes')->nullOnDelete();
            $table->string('port_code', 50)->unique();
            $table->string('label', 100);
            $table->string('connector_type', 40)->default('Type2');
            $table->string('charging_level', 30)->default('AC_Level2');
            $table->decimal('rated_power_kw', 10, 2)->default(7.40);
            $table->decimal('max_power_limit_kw', 10, 2)->nullable();
            $table->string('status', 30)->default('offline');
            $table->string('safety_status', 30)->default('safe');
            $table->string('qr_code_token', 100)->unique();
            $table->boolean('supports_smart_charging')->default(false);
            $table->timestamp('last_status_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['station_id', 'status']);
            $table->index(['agent_box_id', 'is_active']);
        });

        Schema::create('charging_port_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('charging_port_id')->constrained('charging_ports')->cascadeOnDelete();
            $table->foreignId('station_id')->constrained('agent_stations')->cascadeOnDelete();
            $table->foreignId('agent_box_id')->nullable()->constrained('agent_boxes')->nullOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('reason')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['charging_port_id', 'started_at']);
            $table->index(['station_id', 'to_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charging_port_status_logs');
        Schema::dropIfExists('charging_ports');

        Schema::table('agent_stations', function (Blueprint $table) {
            $table->dropForeign(['compliance_approved_by']);
            $table->dropIndex(['compliance_status', 'operational_status']);
            $table->dropIndex(['region', 'is_active']);
            $table->dropColumn([
                'station_owner',
                'cpo_name',
                'emsp_name',
                'station_category',
                'is_public',
                'operational_status',
                'compliance_status',
                'compliance_approved_by',
                'compliance_approved_at',
                'compliance_notes',
                'safety_status',
                'installation_date',
                'operating_hours',
                'max_power_kw',
                'max_station_load_kw',
                'electricity_supply_info',
                'transformer_info',
                'dno_name',
                'fire_protection_info',
                'accessibility_info',
                'contact_phone',
                'contact_email',
                'supports_standard_charging',
                'supports_premium_charging',
                'supports_battery_swap',
            ]);
        });
    }
};
