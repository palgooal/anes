<?php

use App\Services\Rtc\RtcRollbackGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per meeting generation of a booking (ANIS-RTC-005-DATABASE 3.1). Any row for a
     * booking is its channel pin (N-02); rows are never deleted while the booking exists.
     * active_booking_id is unique, so a booking has at most one generation that is not ended
     * (D-06-C01). No personal data is stored. The bookings table does not change.
     */
    public function up(): void
    {
        Schema::create('booking_rtc_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('generation');
            $table->unsignedBigInteger('active_booking_id')->nullable()->unique();
            $table->char('room_name', 32)->unique();
            $table->char('provider_identity', 24);
            $table->char('beneficiary_identity', 24);
            $table->string('mode', 10)->default('video');
            $table->string('status', 16)->default('provisioned');
            $table->dateTime('scheduled_ends_at');
            $table->dateTime('effective_ends_at');
            $table->unsignedSmallInteger('extended_seconds')->default(0);
            $table->string('extension_state', 10)->nullable();
            $table->dateTime('extended_at')->nullable();
            $table->foreignId('extended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('deadline_seq')->default(0);
            $table->dateTime('room_created_at')->nullable();
            $table->dateTime('end_claimed_at')->nullable();
            $table->dateTime('end_verified_at')->nullable();
            $table->string('end_reason', 24)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('capacity_released_at')->nullable();
            $table->timestamps();

            $table->unique(['booking_id', 'generation']);
            $table->index(['status', 'effective_ends_at']);
            $table->index(['booking_id', 'capacity_released_at']);
        });
    }

    /**
     * Refused before any change while RTC data would be lost (RTC05-V04).
     */
    public function down(): void
    {
        RtcRollbackGuard::assertRollbackAllowed();

        Schema::dropIfExists('booking_rtc_sessions');
    }
};
