<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('business_date');
            $table->unsignedBigInteger('sales_total');
            $table->unsignedInteger('sales_count');
            $table->unsignedBigInteger('payments_total');
            $table->unsignedInteger('payments_count');
            $table->unsignedInteger('unmatched_count');
            $table->unsignedBigInteger('expenses_total');
            $table->unsignedInteger('expenses_count');
            $table->string('currency', 3)->default('KES');
            $table->text('note')->nullable();
            $table->timestamp('closed_at');
            $table->timestamps();
            $table->unique(['business_id', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_closings');
    }
};
