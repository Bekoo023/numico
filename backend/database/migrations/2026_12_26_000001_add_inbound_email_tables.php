<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M4 (phase 6): a personal address per user for forwarding receipts, and one row per received
 * mail and per attachment. No subject, body or sender text is stored, only what the user needs
 * to see what happened to a forwarded mail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inboxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            // Lookup by hash; the encrypted copy (APP_KEY) only serves to show the address again.
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->json('extra_senders')->nullable();
            $table->timestamp('revoked_at')->nullable();
            // Equal to user_id while the address is active, then null: one active address per user.
            $table->unsignedBigInteger('active_user_id')->nullable()->unique();
            $table->timestamps();
            $table->index('user_id');
        });

        Schema::create('inbound_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            $table->foreignId('inbox_id')->constrained('inboxes')->cascadeOnDelete();
            $table->string('email_id', 100);
            // 0 = the mail itself; 1..n = its attachments in the order Resend lists them.
            $table->unsignedSmallInteger('attachment_index');
            $table->string('status', 20);
            $table->string('reason', 40)->nullable();
            $table->string('filename')->nullable();
            $table->unsignedBigInteger('receipt_id')->nullable();
            $table->timestamps();
            $table->unique(['inbox_id', 'email_id', 'attachment_index']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        // Intentionally empty: these tables explain where receipts came from.
    }
};
