<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M2 (phase 4): bank import and matching. Additive only: three new tables and one nullable
 * column on receipts. Existing receipts keep every value; bank_transaction_id starts empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            $table->string('bank', 20);
            $table->string('original_name');
            $table->char('sha256', 64);
            // preview: parsed, nothing imported yet · committed: transactions were added.
            $table->string('status', 20);
            $table->string('account_iban', 34)->nullable();
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedInteger('row_count');
            $table->unsignedInteger('new_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            // Parsed rows, kept only between preview and commit, then cleared.
            $table->longText('preview_rows')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            $table->foreignId('bank_import_id')->constrained('bank_imports')->cascadeOnDelete();
            $table->string('account_iban', 34)->nullable();
            $table->date('booked_on');
            // Negative for money going out, positive for money coming in.
            $table->bigInteger('amount_cents');
            $table->char('currency', 3);
            $table->string('counterparty_name')->nullable();
            $table->string('counterparty_iban', 34)->nullable();
            $table->text('description')->nullable();
            $table->string('bank_reference', 100)->nullable();
            // Same transaction in a later, overlapping import gives the same fingerprint.
            $table->char('fingerprint', 64);
            $table->timestamps();
            $table->unique(['user_id', 'fingerprint']);
            $table->index(['user_id', 'booked_on']);
            $table->index(['user_id', 'amount_cents']);
        });

        Schema::create('receipt_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            $table->foreignId('receipt_id')->constrained('receipts')->cascadeOnDelete();
            $table->foreignId('bank_transaction_id')->constrained('bank_transactions')->cascadeOnDelete();
            $table->unsignedSmallInteger('score');
            // suggested · accepted · rejected
            $table->string('status', 20);
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['receipt_id', 'bank_transaction_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            // The accepted payment for this receipt. Unique: a payment confirms at most one receipt.
            // No foreign-key constraint: on SQLite adding one rebuilds the whole receipts table. Bank
            // transactions are only deleted with the account, which clears this column first.
            $table->unsignedBigInteger('bank_transaction_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        // Intentionally empty: these tables hold imported bank data and the user's decisions.
    }
};
