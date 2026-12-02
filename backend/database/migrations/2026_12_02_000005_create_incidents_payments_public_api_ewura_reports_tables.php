<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 50)->unique();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('agent_stations')->nullOnDelete();
            $table->foreignId('charging_port_id')->nullable()->constrained('charging_ports')->nullOnDelete();
            $table->foreignId('charging_session_id')->nullable()->constrained('charging_sessions')->nullOnDelete();
            $table->string('category', 40);
            $table->string('priority', 20)->default('medium');
            $table->string('status', 30)->default('submitted');
            $table->text('description');
            $table->json('attachments')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('response_deadline_at')->nullable();
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index(['station_id', 'category']);
        });

        Schema::create('cash_payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('agent_stations')->nullOnDelete();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->foreignId('received_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount_tzs', 16, 2);
            $table->string('receipt_number', 60)->unique();
            $table->string('reconciliation_status', 30)->default('pending');
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reconciled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['agent_id', 'reconciliation_status'], 'cpt_agent_recon_idx');
        });

        Schema::create('card_payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->string('gateway_name', 60)->default('unconfigured');
            $table->string('authorization_code', 100)->nullable();
            $table->string('card_brand', 30)->nullable();
            $table->string('card_last4', 4)->nullable();
            $table->decimal('amount_tzs', 16, 2);
            $table->string('status', 30)->default('unconfigured');
            $table->string('provider_reference', 120)->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 120);
            $table->string('organization', 160);
            $table->string('api_key_hash', 128)->unique();
            $table->string('api_key_prefix', 16);
            $table->json('scopes')->nullable();
            $table->unsignedInteger('rate_limit_per_minute')->default(60);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('api_request_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->nullOnDelete();
            $table->string('endpoint', 200);
            $table->string('method', 10);
            $table->unsignedSmallInteger('status_code');
            $table->string('ip_address', 45)->nullable();
            $table->unsignedInteger('response_time_ms')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['api_client_id', 'created_at']);
        });

        Schema::create('ewura_reporting_periods', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 20)->unique();
            $table->string('label', 100);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->default('open');
            $table->timestamps();
        });

        Schema::create('ewura_report_exports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('reporting_period_id')->nullable()->constrained('ewura_reporting_periods')->nullOnDelete();
            $table->string('report_type', 60);
            $table->string('format', 20)->default('csv');
            $table->string('file_path');
            $table->foreignId('exported_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('exported_at');
            $table->string('submission_status', 40)->default('generated_not_submitted');
            $table->string('submission_reference', 100)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->json('summary_metrics')->nullable();
            $table->timestamps();

            $table->index(['report_type', 'exported_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ewura_report_exports');
        Schema::dropIfExists('ewura_reporting_periods');
        Schema::dropIfExists('api_request_logs');
        Schema::dropIfExists('api_clients');
        Schema::dropIfExists('card_payment_transactions');
        Schema::dropIfExists('cash_payment_transactions');
        Schema::dropIfExists('incidents');
    }
};
