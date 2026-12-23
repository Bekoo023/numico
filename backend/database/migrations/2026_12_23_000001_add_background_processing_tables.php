<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M1 (phase 1): background extraction. Additive only: nullable columns, one column with a
 * default, and new tables. Existing receipts keep every value; their version becomes 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->string('source', 20)->nullable();
            $table->uuid('batch_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('vendor_key')->nullable();
            $table->string('review_reason', 50)->nullable();
            $table->string('confirmed_by_type', 20)->nullable();
            // Raised on every new extraction request and every user correction; a job only
            // writes its result while the version it was dispatched for is still current.
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('claimed_until')->nullable();
            $table->index(['user_id', 'batch_id']);
            $table->index(['status', 'claimed_until']);
        });

        Schema::create('processing_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            $table->foreignId('receipt_id')->constrained('receipts')->cascadeOnDelete();
            $table->unsignedInteger('receipt_version');
            $table->unsignedTinyInteger('attempt')->default(1);
            $table->string('status', 20);
            $table->string('error_reason', 30)->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedBigInteger('cost_micros')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'receipt_id']);
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->string('event', 50);
            $table->string('actor_type', 20);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'subject_type', 'subject_id']);
        });

        Schema::create('exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('gebruikers')->cascadeOnDelete();
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->unsignedInteger('receipt_count');
            $table->json('receipt_ids');
            $table->timestamp('stale_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        // Intentionally empty: these columns and tables hold processing history and audit data.
    }
};
