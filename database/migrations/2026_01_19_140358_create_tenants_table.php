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
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('app_identifier')->unique(); // Unique identifier for the app
            $table->text('paystack_public_key'); // Will be encrypted at model level
            $table->text('paystack_secret_key'); // Will be encrypted at model level
            $table->string('webhook_url')->nullable(); // URL to notify tenant app
            $table->string('redirect_url'); // Where to redirect users after payment
            $table->boolean('is_active')->default(true);
            $table->boolean('is_test_mode')->default(false); // Support test/live environments
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
