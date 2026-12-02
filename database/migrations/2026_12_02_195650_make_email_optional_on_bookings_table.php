<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * MB-D5: a booking entered by the administrator may have no email. The column only
     * becomes nullable: length, values and every other column are unchanged. A booking
     * from the website still requires an email (BookingService::BENEFICIARY_RULES).
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('email', 191)->nullable()->change();
        });
    }

    /**
     * Restores NOT NULL. Refused before any change while a booking has no email: no
     * booking is deleted and no placeholder address is written, so the rollback stops
     * and this migration stays recorded as run, matching the schema.
     */
    public function down(): void
    {
        if (DB::table('bookings')->whereNull('email')->exists()) {
            throw new RuntimeException('Rollback refused: some bookings have no email, so bookings.email cannot become required again. Nothing was changed.');
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('email', 191)->nullable(false)->change();
        });
    }
};
