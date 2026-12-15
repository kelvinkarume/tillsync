<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('plan_key', 40)->default('trial');
            $table->string('status', 30)->default('trial');
            $table->timestamp('started_at');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->string('billing_provider', 40)->nullable();
            $table->string('provider_reference', 120)->nullable();
            $table->timestamps();
            $table->index(['status', 'trial_ends_at']);
        });

        $now = CarbonImmutable::now();
        $trialEndsAt = $now->addDays(max(0, (int) config('tillsync.trial_days', 14)));
        DB::table('businesses')->orderBy('id')->chunk(100, function ($businesses) use ($now, $trialEndsAt) {
            DB::table('business_subscriptions')->insert($businesses->map(fn ($business) => [
                'business_id' => $business->id,
                'plan_key' => 'trial',
                'status' => 'trial',
                'started_at' => $now,
                'trial_ends_at' => $trialEndsAt,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_subscriptions');
    }
};
