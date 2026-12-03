<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Session results (SR-1 to SR-7). Results are versions that are never changed: the
     * first is the provider's record, each approved correction adds the next one. The
     * reason, the note and every proposed or decided text are stored encrypted (text
     * columns, because ciphertext is longer than the plain text).
     */
    public function up(): void
    {
        Schema::create('session_result_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            // "correction": the provider's request. "review": opened by the administrator (SCOPE-6.8).
            $table->string('kind', 20);
            // The booking while the review is open, null once decided: one open review per booking.
            $table->unsignedBigInteger('open_booking_id')->nullable()->unique();
            $table->unsignedSmallInteger('base_version');
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->text('opening_reason');
            $table->foreignId('proposed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('proposed_outcome', 20)->nullable();
            $table->text('proposed_reason')->nullable();
            $table->text('proposed_note')->nullable();
            $table->dateTime('proposed_at')->nullable();
            // open, approved, rejected, closed
            $table->string('status', 20);
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('decision_reason')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->index(['booking_id', 'id']);
        });

        Schema::create('session_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('outcome', 20);
            $table->text('reason')->nullable();
            $table->text('note')->nullable();
            // The provider who documented the session; it stays the author of every version.
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            // The approved review that created this version; null for the first one.
            $table->foreignId('review_id')->nullable()->unique()->constrained('session_result_reviews')->restrictOnDelete();
            $table->dateTime('created_at');
            $table->unique(['booking_id', 'version']);
        });
    }

    /**
     * Refused before any change while a result or a review exists: they are never dropped.
     */
    public function down(): void
    {
        if (DB::table('session_results')->exists() || DB::table('session_result_reviews')->exists()) {
            throw new RuntimeException('Rollback refused: session results or reviews exist and are never dropped. Nothing was changed.');
        }

        Schema::dropIfExists('session_results');
        Schema::dropIfExists('session_result_reviews');
    }
};
