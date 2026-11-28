<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 80)->unique();
            $table->string('name', 150);
            $table->string('account_type', 30)->index(); // asset, liability, equity, revenue, expense
            $table->string('category', 50)->index(); // company_revenue, agent_commission, agent_available, agent_escrow, payment_clearing, electricity_cost, refund_reversal, settlement
            $table->string('owner_type', 100)->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('currency', 10)->default('TZS');
            $table->decimal('balance', 16, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['owner_type', 'owner_id']);
        });

        Schema::create('ledger_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 80)->unique();
            $table->string('idempotency_key', 120)->unique();
            $table->string('transaction_type', 50)->index();
            $table->string('description');
            $table->decimal('total_amount', 16, 2);
            $table->string('currency', 10)->default('TZS');
            $table->string('status', 20)->default('posted')->index(); // posted, reversed
            $table->foreignId('reverses_transaction_id')->nullable()->constrained('ledger_transactions')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamp('posted_at')->index();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ledger_transaction_id')->constrained('ledger_transactions')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('entry_type', 10)->index(); // debit, credit
            $table->decimal('amount', 16, 2);
            $table->decimal('balance_after', 16, 2);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ledger_account_id', 'created_at']);
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_id')->unique()->constrained('agents')->cascadeOnDelete();
            $table->string('currency', 10)->default('TZS');
            $table->decimal('available_balance', 16, 2)->default(0);
            $table->decimal('escrow_balance', 16, 2)->default(0);
            $table->decimal('total_earned', 16, 2)->default(0);
            $table->decimal('total_electricity_deducted', 16, 2)->default(0);
            $table->decimal('total_withdrawn', 16, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('wallet_id')->constrained('wallets')->cascadeOnDelete();
            $table->foreignId('ledger_transaction_id')->nullable()->constrained('ledger_transactions')->nullOnDelete();
            $table->string('reference', 80)->unique();
            $table->string('bucket', 20)->index(); // available, escrow
            $table->string('direction', 10); // credit, debit
            $table->decimal('amount', 16, 2);
            $table->decimal('balance_after', 16, 2);
            $table->string('description');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_transactions');
        Schema::dropIfExists('ledger_accounts');
    }
};
