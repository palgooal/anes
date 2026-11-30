<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Availability (ANIS-AVAILABILITY-001, simplified E1 plan approved 2026-11-30).
     *
     * availability_rules: weekly windows in local wall-clock time and local dates,
     * never converted to UTC when stored (AVL-BR-02). A one-day extra window is a
     * rule whose effective_from equals effective_to.
     *
     * availability_blocks: leave (service_provider_id set, no reason, AVL-BR-17) and
     * general closures (service_provider_id null, reason required, AVL-BR-22). Full
     * local days use start_date..end_date (AVL-BR-03); part of one day uses the UTC
     * instants starts_at..ends_at (AVL-BR-04). Exactly one shape is filled.
     *
     * operation_locks: named lock rows outside the catalog (BKE-TD-04).
     */
    public function up(): void
    {
        Schema::create('availability_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_provider_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('delivery_method', 20);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->index(['service_provider_id', 'weekday']);
        });

        Schema::create('availability_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_provider_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamps();

            $table->index(['service_provider_id', 'start_date']);
            $table->index(['service_provider_id', 'starts_at']);
        });

        Schema::create('operation_locks', function (Blueprint $table) {
            $table->string('name', 40)->primary();
        });

        DB::table('operation_locks')->insert(['name' => 'closures']);
    }

    public function down(): void
    {
        Schema::dropIfExists('operation_locks');
        Schema::dropIfExists('availability_blocks');
        Schema::dropIfExists('availability_rules');
    }
};
