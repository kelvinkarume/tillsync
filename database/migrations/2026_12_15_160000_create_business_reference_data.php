<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table): void {
            $table->char('code', 3)->primary();
            $table->string('name', 80);
            $table->string('symbol', 8);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['business_id', 'is_active']);
        });

        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 100);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->char('currency_code', 3)->default('KES');
            $table->foreign('currency_code')->references('code')->on('currencies');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('currencies')->insert([
            ['code' => 'KES', 'name' => 'Kenyan Shilling', 'symbol' => 'KSh', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'TZS', 'name' => 'Tanzanian Shilling', 'symbol' => 'TSh', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'symbol' => 'USh', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'RWF', 'name' => 'Rwandan Franc', 'symbol' => 'RF', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'ZAR', 'name' => 'South African Rand', 'symbol' => 'R', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('expense_categories')->insert(collect([
            ['rent', 'Rent'], ['utilities', 'Utilities'], ['salaries', 'Salaries and wages'],
            ['supplies', 'Stock and supplies'], ['transport', 'Transport'], ['fees', 'Fees and charges'],
            ['maintenance', 'Maintenance'], ['other', 'Other'],
        ])->map(fn (array $category) => [
            'slug' => $category[0], 'name' => $category[1], 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ])->all());

        DB::table('subscription_plans')->insert([
            'key' => 'trial',
            'name' => 'Free trial',
            'trial_days' => max(0, (int) config('tillsync.trial_days', 14)),
            'amount_minor' => 0,
            'currency_code' => 'KES',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('currencies');
    }
};
