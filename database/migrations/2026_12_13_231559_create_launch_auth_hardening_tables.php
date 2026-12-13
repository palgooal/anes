<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Launch hardening of the sign-in (ANIS-AUTH-OTP-001, PND-AUTH-01 to 11, DEC-AUTH-008):
     *
     * - one_time_codes.failed_attempts: five wrong tries per code, then the code is dead (REQ-AUTH-07).
     * - otp_guards and otp_guard_events: the per-number (or per-account) and per-purpose
     *   issue limits and the escalating lock (REQ-AUTH-09, 12 to 16). The subject is a keyed
     *   hash, never the number itself.
     * - trusted_devices: a staff device trusted for 30 days after a full sign-in (REQ-AUTH-18 to 23).
     * - phone_changes: the minimal recovery of a beneficiary's number (REQ-AUTH-28 to 32).
     * - security_events: the minimal security log, kept 90 days (DEC-AUTH-008).
     *
     * Every "remember me" token is cleared: the 400-day recaller cookie is gone (GAP-AUTH-06 and 07).
     */
    public function up(): void
    {
        Schema::table('one_time_codes', function (Blueprint $table) {
            $table->unsignedTinyInteger('failed_attempts')->default(0)->after('consumed_at');
        });

        Schema::create('otp_guards', function (Blueprint $table) {
            $table->id();
            $table->char('subject', 64)->unique();
            $table->unsignedTinyInteger('level')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->timestamps();
        });

        Schema::create('otp_guard_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('otp_guard_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->timestamp('created_at');

            $table->index(['otp_guard_id', 'kind', 'created_at']);
        });

        Schema::create('trusted_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('phone_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('new_phone', 15);
            $table->string('status', 16);
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['new_phone', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 48);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('subject_hash', 64)->nullable();
            $table->char('phone_tail', 2)->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at');

            $table->index('created_at');
            $table->index(['type', 'created_at']);
        });

        DB::table('users')->whereNotNull('remember_token')->update(['remember_token' => null]);
    }

    /**
     * Reverse the migrations. The security log, the trust and the recovery state go with them.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('phone_changes');
        Schema::dropIfExists('trusted_devices');
        Schema::dropIfExists('otp_guard_events');
        Schema::dropIfExists('otp_guards');

        Schema::table('one_time_codes', function (Blueprint $table) {
            $table->dropColumn('failed_attempts');
        });
    }
};
