<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: existing accounts keep working and start as "not yet verified".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('gebruikers', 'email_verified_at')) {
            Schema::table('gebruikers', function (Blueprint $table) {
                $table->timestamp('email_verified_at')->nullable()->after('email');
            });
        }
    }

    public function down(): void
    {
        // Intentionally empty: dropping the column would erase verification history.
    }
};
