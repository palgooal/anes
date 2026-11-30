<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_phone_locks', function (Blueprint $table) {
            $table->string('phone', 20)->primary();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->foreignId('reserved_provider_id')->constrained('service_providers')->restrictOnDelete();
            $table->string('phone', 20);
            $table->string('name', 150);
            $table->string('email', 191);
            $table->string('city', 150);
            $table->string('hospital', 150);
            $table->unsignedTinyInteger('age');
            $table->string('gender', 10);
            $table->string('delivery_method', 20);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('buffer_minutes');
            $table->string('status', 20)->default('held');
            $table->dateTime('hold_expires_at');
            $table->char('journey_token', 64);
            $table->boolean('is_demo')->default(false);
            $table->dateTime('phone_verified_at')->nullable();
            // SIM-D04: verification belongs to this hold, never to a login account.
            $table->string('otp_hash')->nullable();
            $table->uuid('otp_generation')->nullable();
            $table->dateTime('otp_expires_at')->nullable();
            $table->dateTime('otp_sent_at')->nullable();
            $table->dateTime('otp_invalidated_at')->nullable();
            $table->dateTime('otp_consumed_at')->nullable();
            $table->unsignedTinyInteger('otp_attempts')->default(0);
            $table->timestamps();
            $table->index(['reserved_provider_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
            $table->index(['phone', 'status']);
        });

        Schema::create('booking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('event', 40);
            $table->dateTime('created_at');
            $table->index(['booking_id', 'event', 'created_at']);
        });

        Schema::table('whatsapp_message_logs', function (Blueprint $table) {
            $table->foreignId('booking_id')->nullable()->constrained()->restrictOnDelete();
            $table->uuid('booking_otp_generation')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_message_logs', function (Blueprint $table) {
            $table->dropForeign(['booking_id']);
            $table->dropColumn(['booking_id', 'booking_otp_generation']);
        });
        Schema::dropIfExists('booking_events');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_phone_locks');
    }
};
