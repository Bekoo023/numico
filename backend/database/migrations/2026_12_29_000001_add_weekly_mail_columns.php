<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M7: the weekly mail to users, and payments that never get a receipt (rent, tax). Nullable columns only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gebruikers', function (Blueprint $table) {
            $table->timestamp('weekly_mail_off_at')->nullable();
            // Monday of the last week that was mailed, so nobody gets it twice.
            $table->date('weekly_mail_sent_for')->nullable();
        });
        Schema::table('bank_transactions', function (Blueprint $table) {
            // once: only this payment. always: every payment to this counterparty.
            $table->string('no_receipt', 10)->nullable();
        });
    }

    public function down(): void
    {
        // Intentionally empty: the columns hold choices of users.
    }
};
