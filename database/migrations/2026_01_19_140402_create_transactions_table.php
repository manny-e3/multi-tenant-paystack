<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->onDelete('cascade');
            $table->string('reference')->unique(); // Paystack transaction reference
            $table->string('email');
            $table->decimal('amount', 15, 2); // Support large amounts with 2 decimal places
            $table->string('currency', 3)->default('NGN');
            $table->enum('status', ['pending', 'successful', 'failed', 'abandoned'])->default('pending');
            $table->string('channel')->nullable(); // card, bank, ussd, etc.
            $table->text('gateway_response')->nullable(); // Response from Paystack
            $table->json('metadata')->nullable(); // Custom metadata from tenant
            $table->json('raw_payload')->nullable(); // Full webhook/callback payload
            $table->timestamp('paid_at')->nullable();
            $table->string('paystack_access_code')->nullable();
            $table->string('authorization_url')->nullable();
            $table->boolean('webhook_processed')->default(false);
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['tenant_id', 'status']);
            $table->index('reference');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
