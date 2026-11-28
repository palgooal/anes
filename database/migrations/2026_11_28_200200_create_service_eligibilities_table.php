<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Eligibility links between a service provider and a service (ANIS-DEV-DEC-003).
     *
     * Removing a link deletes its row; its history is kept in the audit log (TD-02).
     * Neither a service nor a profile can be deleted while it has links.
     */
    public function up(): void
    {
        Schema::create('service_eligibilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_provider_id')->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['service_id', 'service_provider_id']);
            $table->index('service_provider_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_eligibilities');
    }
};
