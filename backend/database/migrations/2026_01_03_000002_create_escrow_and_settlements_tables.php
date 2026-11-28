<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escrow_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_id')->unique()->constrained('agents')->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->decimal('balance', 16, 2)->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('escrow_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('escrow_account_id')->constrained('escrow_accounts')->restrictOnDelete();
            $table->string('reference', 80)->unique();
            $table->string('idempotency_key', 120)->unique();
            $table->string('swap_reference', 80)->nullable()->index();
            $table->string('direction', 30)->index(); // hold, deduct_electricity, release, refund
            $table->decimal('amount', 16, 2);
            $table->decimal('balance_after', 16, 2);
            $table->string('status', 20)->default('held')->index(); // held, reconciled, released, disputed, reversed
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('reconciliations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
            $table->foreignId('escrow_transaction_id')->nullable()->constrained('escrow_transactions')->nullOnDelete();
            $table->string('swap_reference', 80)->unique();
            $table->string('recharge_reference', 80)->unique();
            $table->decimal('gross_commission', 16, 2);
            $table->decimal('electricity_cost', 16, 2);
            $table->decimal('net_profit_released', 16, 2);
            $table->decimal('shortfall_amount', 16, 2)->default(0);
            $table->string('status', 20)->default('completed')->index(); // completed, manual_review, disputed
            $table->unsignedBigInteger('verified_reading_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payout_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 80)->unique();
            $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
            $table->decimal('amount', 16, 2);
            $table->string('destination_phone', 20);
            $table->string('provider', 30); // mpesa, mixx, airtel
            $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected, processing, completed, failed
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('payout_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('payout_request_id')->constrained('payout_requests')->restrictOnDelete();
            $table->string('provider_reference', 100)->nullable()->unique();
            $table->decimal('amount', 16, 2);
            $table->string('status', 20)->default('pending');
            $table->json('raw_response')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 80)->unique();
            $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
            $table->foreignId('payout_request_id')->nullable()->constrained('payout_requests')->nullOnDelete();
            $table->foreignId('ledger_transaction_id')->nullable()->constrained('ledger_transactions')->nullOnDelete();
            $table->decimal('amount', 16, 2);
            $table->timestamp('settled_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlements');
        Schema::dropIfExists('payout_transactions');
        Schema::dropIfExists('payout_requests');
        Schema::dropIfExists('reconciliations');
        Schema::dropIfExists('escrow_transactions');
        Schema::dropIfExists('escrow_accounts');
    }
};
