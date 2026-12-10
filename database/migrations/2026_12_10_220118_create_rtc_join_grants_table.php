<?php

use App\Services\Rtc\RtcRollbackGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per issued join credential (ANIS-RTC-005-DATABASE 3.2). Only hashes are kept:
     * never a token, raw join id, cookie value, key or IP address (D-06-C05). live_key is
     * unique, so each role has at most one live connection (D-06-C02).
     */
    public function up(): void
    {
        Schema::create('rtc_join_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_rtc_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 12);
            $table->char('join_id_hash', 64)->unique();
            $table->char('admission_hash', 64)->unique();
            $table->char('browser_session_hash', 64);
            $table->dateTime('issued_at')->index();
            $table->dateTime('connect_by');
            $table->dateTime('activated_at')->nullable();
            $table->string('participant_sid', 40)->nullable();
            $table->string('live_key', 40)->nullable()->unique();
            $table->dateTime('revoked_at')->nullable();
            $table->string('revoke_reason', 24)->nullable();

            $table->index(['booking_rtc_session_id', 'role', 'revoked_at']);
        });
    }

    /**
     * Refused before any change while RTC data would be lost (RTC05-V04).
     */
    public function down(): void
    {
        RtcRollbackGuard::assertRollbackAllowed();

        Schema::dropIfExists('rtc_join_grants');
    }
};
