<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The current meeting link of a remote booking (LNK-1): one row per booking at most,
     * replaced in place so no earlier link is kept. The link is stored encrypted (a text
     * column, because ciphertext is longer than the plain text). No existing table changes.
     */
    public function up(): void
    {
        Schema::create('booking_meeting_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->text('url');
            // The administrator who set the current link.
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Refused before any change while a link exists: dropping it would lose data (19.4).
     */
    public function down(): void
    {
        if (DB::table('booking_meeting_links')->exists()) {
            throw new RuntimeException('Rollback refused: meeting links exist and would be lost. Nothing was changed.');
        }

        Schema::dropIfExists('booking_meeting_links');
    }
};
