<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('payment_channel_id')->constrained()->restrictOnDelete();
            $table->string('category', 40);
            $table->string('description', 180);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('KES');
            $table->string('receipt_reference', 100)->nullable();
            $table->timestamp('incurred_at');
            $table->timestamps();
            $table->index(['business_id', 'incurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
