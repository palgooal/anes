<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Technical lock rows (docs/03-design/ANIS-SERVICES-002.md 1.4.1, REV-TD-01).
     *
     * Creating and reordering services first lock the permanent row "services"
     * with SELECT ... FOR UPDATE. Locking rows of the services table cannot
     * serialise inserts into an empty table, and gap locks depend on an isolation
     * level that is not verified; a lock on an existing primary-key row does not.
     * The row holds no service data and is never changed by the application.
     */
    public function up(): void
    {
        Schema::create('catalog_locks', function (Blueprint $table) {
            $table->string('name', 40)->primary();
        });

        DB::table('catalog_locks')->insert(['name' => 'services']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalog_locks');
    }
};
