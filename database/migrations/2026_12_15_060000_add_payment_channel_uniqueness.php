<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_channels', function (Blueprint $table) {
            $table->unique(['business_id', 'name'], 'payment_channels_business_name_unique');
            $table->unique(['business_id', 'type', 'account_reference'], 'payment_channels_business_account_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payment_channels', function (Blueprint $table) {
            $table->dropUnique('payment_channels_business_name_unique');
            $table->dropUnique('payment_channels_business_account_unique');
        });
    }
};
