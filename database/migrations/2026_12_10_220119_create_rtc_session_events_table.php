<?php

use App\Services\Rtc\RtcRollbackGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only technical log of meetings (ANIS-RTC-005-DATABASE 3.3). detail holds
     * allow-listed keys only (D-06-C06); external_id is unique so a webhook is applied once
     * (D-06-C07).
     */
    public function up(): void
    {
        Schema::create('rtc_session_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_rtc_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source', 12);
            $table->string('event', 40);
            $table->string('external_id', 64)->nullable()->unique();
            $table->string('role', 12)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('detail')->nullable();
            $table->dateTime('occurred_at', 3)->index();

            $table->index(['booking_rtc_session_id', 'occurred_at']);
        });
    }

    /**
     * The first RTC migration rolled back: it checks all four tables before anything is
     * dropped, so a refusal leaves every table in place (RTC05-V04, V04-C03).
     */
    public function down(): void
    {
        RtcRollbackGuard::assertRollbackAllowed();

        Schema::dropIfExists('rtc_session_events');
    }
};
