<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 80)->unique();
            $table->string('idempotency_key', 120)->unique();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('payable_type', 120)->nullable();
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->string('provider', 30)->index(); // mpesa, mixx, airtel
            $table->string('phone_number', 20);
            $table->decimal('amount', 16, 2);
            $table->string('currency', 10)->default('TZS');
            $table->string('status', 20)->default('initiated')->index(); // initiated, pending, succeeded, failed, expired, refunded
            $table->string('provider_reference', 120)->nullable()->unique();
            $table->text('failure_reason')->nullable();
            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['payable_type', 'payable_id']);
        });

        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('provider', 30)->index();
            $table->string('event_id', 120)->nullable();
            $table->string('idempotency_key', 150)->unique();
            $table->boolean('signature_valid')->default(false);
            $table->json('payload');
            $table->json('headers')->nullable();
            $table->string('processing_status', 20)->default('received')->index(); // received, processed, ignored, failed
            $table->text('error_message')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('reference', 80)->unique();
            $table->decimal('amount', 16, 2);
            $table->string('reason');
            $table->string('status', 20)->default('pending')->index(); // pending, completed, failed
            $table->string('provider_refund_reference', 120)->nullable();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payment_webhooks');
        Schema::dropIfExists('payments');
    }
};
