<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_channels', function (Blueprint $table): void {
            $table->string('daraja_shortcode')->nullable();
            $table->string('daraja_callback_status', 24)->default('unconfigured');
            $table->timestamp('daraja_callback_registered_at')->nullable();
            $table->string('daraja_callback_error', 500)->nullable();
        });

        DB::table('payment_channels')->whereIn('type', ['mpesa_till', 'mpesa_paybill'])
            ->whereNotNull('account_reference')->update(['daraja_shortcode' => DB::raw('account_reference')]);

        $duplicateShortcodes = DB::table('payment_channels')->select('daraja_shortcode')
            ->whereNotNull('daraja_shortcode')->groupBy('daraja_shortcode')->havingRaw('COUNT(*) > 1')->pluck('daraja_shortcode');

        foreach ($duplicateShortcodes as $shortcode) {
            $duplicateIds = DB::table('payment_channels')->where('daraja_shortcode', $shortcode)->orderBy('id')->pluck('id');
            foreach ($duplicateIds->skip(1) as $id) {
                DB::table('payment_channels')->where('id', $id)->update([
                    'daraja_shortcode' => null,
                    'daraja_callback_status' => 'failed',
                    'daraja_callback_error' => 'This shortcode is already connected to another business workspace.',
                ]);
            }
        }

        Schema::table('payment_channels', function (Blueprint $table): void {
            $table->unique('daraja_shortcode');
        });
    }

    public function down(): void
    {
        Schema::table('payment_channels', function (Blueprint $table): void {
            $table->dropUnique(['daraja_shortcode']);
            $table->dropColumn(['daraja_shortcode', 'daraja_callback_status', 'daraja_callback_registered_at', 'daraja_callback_error']);
        });
    }
};
