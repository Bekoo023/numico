<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M6: which mails to the owner were sent, so clearing the cache never sends one twice. No user data. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_mails', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        // Intentionally empty: without this history every release would be mailed again.
    }
};
