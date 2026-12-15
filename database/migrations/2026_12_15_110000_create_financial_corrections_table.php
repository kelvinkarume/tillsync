<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->morphs('subject');
            $table->string('action', 20)->default('void');
            $table->json('original_state');
            $table->text('reason');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['business_id', 'subject_type', 'subject_id'], 'financial_corrections_subject_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_corrections');
    }
};
