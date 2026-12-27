<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_quotas', function (Blueprint $table) {
            $table->string('scope', 40)->primary();
            $table->foreignId('user_id')->nullable()->constrained('gebruikers')->cascadeOnDelete();
            $table->date('usage_day')->nullable();
            $table->date('usage_month')->nullable();
            $table->unsignedInteger('day_attempts')->default(0);
            $table->unsignedInteger('month_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_quotas');
    }
};
