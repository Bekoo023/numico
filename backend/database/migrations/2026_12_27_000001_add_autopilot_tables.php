<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M5 (phase 7a): the user's switch for automatic help and the AI usage of the chat, so the monthly
 * budget covers every OpenAI call. Additive only: one nullable column and one new table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gebruikers', function (Blueprint $table) {
            // Null: automatic help is on, as it was for every existing account.
            $table->timestamp('autopilot_paused_at')->nullable();
        });

        Schema::create('chat_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedBigInteger('cost_micros')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        // Intentionally empty: the column holds a user's choice and the table usage history.
    }
};
