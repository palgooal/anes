<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bookable services (ANIS-DEV-DEC-008, docs/03-design/ANIS-SERVICES-002.md 1.1).
     *
     * name_key is the SHA-256 of the normalised name (Service::nameKey): a fixed
     * 64-character hex value, so the unique index does not depend on the engine's
     * collation or on index length limits. New services are inactive. Duration and
     * delivery-method rules are enforced by validation and the business layer; no
     * CHECK constraint is added (not supported by the schema builder, not tested
     * on the production engine).
     */
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->char('name_key', 64)->unique();
            $table->text('description');
            $table->unsignedSmallInteger('duration_minutes');
            $table->boolean('supports_remote')->default(true);
            $table->boolean('supports_in_person')->default(false);
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order');
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
