<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->decimal('monthly_fee_tzs', 12, 2);
            $table->unsignedSmallInteger('grace_period_days')->default(7);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('status', 20)->default('active')->index(); // active, grace_period, expired, cancelled
            $table->timestamp('starts_at');
            $table->timestamp('renews_at')->index();
            $table->timestamps();
        });

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('invoice_number', 60)->unique();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->decimal('amount_tzs', 12, 2);
            $table->string('status', 20)->default('unpaid')->index(); // unpaid, paid, overdue
            $table->timestamp('due_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hardware_products', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('sku', 50)->unique();
            $table->string('name', 120);
            $table->decimal('unit_price_tzs', 14, 2);
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->unsignedSmallInteger('warranty_months')->default(12);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hardware_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('order_number', 60)->unique();
            $table->foreignId('agent_id')->constrained('agents')->restrictOnDelete();
            $table->foreignId('hardware_product_id')->constrained('hardware_products')->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('total_amount_tzs', 16, 2);
            $table->string('payment_status', 20)->default('pending')->index(); // pending, paid, cancelled
            $table->string('fulfillment_status', 20)->default('pending')->index(); // pending, assigned, delivered
            $table->timestamps();
        });

        Schema::create('hardware_warranties', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('hardware_order_id')->constrained('hardware_orders')->cascadeOnDelete();
            $table->foreignId('agent_box_id')->constrained('agent_boxes')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hardware_warranties');
        Schema::dropIfExists('hardware_orders');
        Schema::dropIfExists('hardware_products');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
