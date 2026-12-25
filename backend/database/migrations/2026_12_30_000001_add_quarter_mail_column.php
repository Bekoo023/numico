<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M8: remembers for which quarter a user was mailed. One nullable column. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gebruikers', function (Blueprint $table) {
            // First day of that quarter.
            $table->date('quarter_mail_sent_for')->nullable();
        });
    }

    public function down(): void
    {
        // Intentionally empty: without this date users could be mailed twice.
    }
};
