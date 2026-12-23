<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M3 (phase 5): vendor rules that only make suggestions. A rule is never deleted, so every
 * decision in audit_events stays traceable to the rule and version that made the suggestion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            $table->string('vendor_key', 191);
            $table->string('vendor_name');
            $table->string('category');
            $table->bigInteger('max_cents')->nullable();
            $table->string('mode', 20)->default('suggest');
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            // Equal to vendor_key until the rule is revoked, then null: the unique index allows one
            // rule per vendor that is not revoked, on every database (no partial index needed).
            $table->string('active_key', 191)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'active_key']);
            $table->index(['user_id', 'vendor_key']);
        });
    }

    public function down(): void
    {
        // Intentionally empty: rules explain past decisions in the audit log.
    }
};
