<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('plan_key', 40)->default('monthly');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3)->default('KES');
            $table->string('phone_number', 20);
            $table->string('status', 20)->default('pending');
            $table->string('merchant_request_id', 100)->nullable()->index();
            $table->string('checkout_request_id', 100)->nullable()->unique();
            $table->string('mpesa_receipt', 40)->nullable()->unique();
            $table->unsignedInteger('result_code')->nullable();
            $table->string('result_description', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'status', 'created_at']);
        });

        DB::table('subscription_plans')->updateOrInsert(
            ['key' => 'monthly'],
            ['name' => 'Monthly subscription', 'trial_days' => 0, 'amount_minor' => 0, 'currency_code' => 'KES', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
    }
};
