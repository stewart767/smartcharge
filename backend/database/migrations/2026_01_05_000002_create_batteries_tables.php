<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batteries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('serial_number', 80)->unique();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('agent_stations')->nullOnDelete();
            $table->decimal('capacity_kwh', 6, 2)->default(6.00);
            $table->unsignedTinyInteger('state_of_charge_pct')->default(100);
            $table->unsignedTinyInteger('health_pct')->default(100);
            $table->string('status', 30)->default('available')->index(); // available, in_use, depleted, charging, maintenance
            $table->timestamps();
        });

        Schema::create('battery_swaps', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 80)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
            $table->foreignId('issued_battery_id')->constrained('batteries')->restrictOnDelete();
            $table->foreignId('returned_battery_id')->nullable()->constrained('batteries')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->decimal('amount_tzs', 16, 2);
            $table->string('status', 30)->default('pending_payment')->index(); // pending_payment, swapped, recharging, reconciled, disputed, cancelled
            $table->timestamp('swapped_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('battery_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('battery_id')->constrained('batteries')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('reference', 80)->nullable();
            $table->string('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('battery_recharges', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('battery_swap_id')->unique()->constrained('battery_swaps')->restrictOnDelete();
            $table->foreignId('battery_id')->constrained('batteries')->restrictOnDelete();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->restrictOnDelete();
            $table->string('reference', 80)->unique();
            $table->decimal('energy_kwh', 10, 4)->default(0);
            $table->decimal('electricity_cost_tzs', 16, 2)->default(0);
            $table->string('status', 30)->default('charging')->index(); // charging, completed
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('battery_recharges');
        Schema::dropIfExists('battery_movements');
        Schema::dropIfExists('battery_swaps');
        Schema::dropIfExists('batteries');
    }
};
