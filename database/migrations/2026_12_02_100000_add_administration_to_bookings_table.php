<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // Null: capacity is reserved, but nobody is assigned yet (DLV-D01, DLV-D02).
            $table->dateTime('assigned_at')->nullable();
            $table->dateTime('rescheduled_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            // Set only when the account holder proves ownership (SIM-D05), never by matching phones.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['is_demo', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropIndex(['is_demo', 'starts_at']);
            $table->dropColumn(['assigned_at', 'rescheduled_at', 'reminded_at', 'user_id']);
        });
    }
};
