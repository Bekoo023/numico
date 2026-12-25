<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M9: receipt files that must still be removed from storage. No foreign key on purpose: the account
 * is already gone while its files are being removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_deletions', function (Blueprint $table) {
            $table->id();
            $table->string('path', 500);
            $table->boolean('is_directory')->default(false);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        // Intentionally empty: dropping this list would leave files of deleted accounts behind.
    }
};
