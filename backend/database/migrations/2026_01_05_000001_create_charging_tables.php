<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charging_tariffs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('service_tier', 40)->unique(); // standard_direct, premium_direct, battery_swap
            $table->string('name', 100);
            $table->decimal('rate_tzs_per_kwh', 10, 2);
            $table->decimal('grid_cost_tzs_per_kwh', 10, 2)->default(357.00);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('charging_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 80)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->restrictOnDelete();
            $table->foreignId('tariff_id')->constrained('charging_tariffs')->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('service_tier', 40)->index();
            $table->decimal('target_kwh', 10, 4);
            $table->decimal('quoted_amount_tzs', 16, 2);
            $table->decimal('actual_energy_kwh', 10, 4)->default(0);
            $table->decimal('actual_electricity_cost_tzs', 16, 2)->default(0);
            $table->string('status', 30)->default('pending_payment')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('charging_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('charging_session_id')->constrained('charging_sessions')->cascadeOnDelete();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->cascadeOnDelete();
            $table->decimal('energy_kwh', 10, 4);
            $table->decimal('power_kw', 10, 4)->default(0);
            $table->decimal('voltage', 8, 2)->default(0);
            $table->decimal('current', 8, 2)->default(0);
            $table->boolean('is_verified')->default(true);
            $table->timestamp('recorded_at')->index();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charging_readings');
        Schema::dropIfExists('charging_sessions');
        Schema::dropIfExists('charging_tariffs');
    }
};
