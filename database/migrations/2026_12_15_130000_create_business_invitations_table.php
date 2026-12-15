<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('business_invitations')) {
            Schema::create('business_invitations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('email');
                $table->string('role', 30);
                $table->string('token_hash', 64);
                $table->timestamp('expires_at');
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
                $table->index(['email'], 'biz_invites_email_idx');
                $table->unique(['token_hash'], 'biz_invites_token_uq');
                $table->index(
                    ['business_id', 'email', 'accepted_at', 'revoked_at'],
                    'biz_invites_state_idx',
                );
            });
        }

        // MySQL can leave the table and earlier indexes in place when a later
        // DDL statement fails. Make rerunning this migration safe for that case.
        if (! Schema::hasIndex('business_invitations', ['email'])) {
            Schema::table('business_invitations', fn (Blueprint $table) => $table->index(['email'], 'biz_invites_email_idx'));
        }

        if (! Schema::hasIndex('business_invitations', ['token_hash'], 'unique')) {
            Schema::table('business_invitations', fn (Blueprint $table) => $table->unique(['token_hash'], 'biz_invites_token_uq'));
        }

        if (! Schema::hasIndex('business_invitations', ['business_id', 'email', 'accepted_at', 'revoked_at'])) {
            Schema::table('business_invitations', fn (Blueprint $table) => $table->index(
                ['business_id', 'email', 'accepted_at', 'revoked_at'],
                'biz_invites_state_idx',
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('business_invitations');
    }
};
