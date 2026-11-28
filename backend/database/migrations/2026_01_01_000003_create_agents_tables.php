<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('agent_code', 30)->unique();
            $table->string('business_name', 150);
            $table->string('tin_number', 50)->nullable();
            $table->string('nida_number', 50)->nullable()->index();
            $table->string('region', 100)->index();
            $table->string('district', 100)->nullable();
            $table->string('ward', 100)->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending, approved, rejected, suspended, active, inactive
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('agent_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->string('document_type', 50)->index(); // nida, tin, business_license, utility_bill
            $table->string('document_number', 80)->nullable();
            $table->string('file_path');
            $table->string('verification_status', 20)->default('pending')->index(); // pending, verified, rejected
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_stations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 30)->unique();
            $table->string('region', 100)->index();
            $table->string('district', 100)->nullable();
            $table->string('ward', 100)->nullable();
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_stations');
        Schema::dropIfExists('agent_documents');
        Schema::dropIfExists('agents');
    }
};
