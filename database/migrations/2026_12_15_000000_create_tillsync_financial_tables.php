<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('currency', 3)->default('KES');
            $table->string('timezone')->default('Africa/Nairobi');
            $table->timestamps();
        });

        Schema::create('business_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('owner');
            $table->timestamps();
            $table->unique(['business_id', 'user_id']);
        });

        Schema::create('payment_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->enum('type', ['mpesa_till', 'mpesa_paybill', 'bank', 'cash']);
            $table->string('account_reference')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['business_id', 'type']);
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference');
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('KES');
            $table->string('customer_name')->nullable();
            $table->timestamp('sold_at');
            $table->timestamps();
            $table->unique(['business_id', 'reference']);
            $table->index(['business_id', 'sold_at']);
        });

        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_channel_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source')->default('manual');
            $table->string('external_id')->nullable();
            $table->string('idempotency_hash', 64)->nullable();
            $table->string('transaction_code')->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('KES');
            $table->string('payer_name')->nullable();
            $table->string('payer_phone', 20)->nullable();
            $table->string('status')->default('unmatched');
            $table->timestamp('occurred_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'source', 'external_id']);
            $table->unique(['business_id', 'transaction_code']);
            $table->index(['business_id', 'status', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transactions');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('payment_channels');
        Schema::dropIfExists('business_user');
        Schema::dropIfExists('businesses');
    }
};
