<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('reference', 20)->nullable()->unique();
            $table->dateTime('confirmed_at')->nullable();
            // SIM-D04: the confirmation notice. Claimed as "pending" inside the
            // confirming transaction, so only one automatic send can follow.
            $table->string('confirmation_status', 20)->nullable();
            $table->dateTime('confirmation_attempted_at')->nullable();
            $table->index('journey_token');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['journey_token']);
            $table->dropUnique(['reference']);
            $table->dropColumn(['reference', 'confirmed_at', 'confirmation_status', 'confirmation_attempted_at']);
        });
    }
};
