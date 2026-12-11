<?php

use App\Services\Rtc\RtcRollbackGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The central default meeting channel (ANIS-RTC-005-DATABASE 3.4, C-01): one row, one
     * value, "link" until an administrator changes it. No secret, actor or switch copy is
     * kept here; the history is in audit_logs. unique(singleton) refuses a second row.
     */
    public function up(): void
    {
        Schema::create('rtc_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('singleton')->default(true)->unique();
            $table->string('default_channel', 10)->default('link');
            $table->timestamps();
        });
        $this->allowOnlyTheSingletonValue();

        $now = now();
        DB::table('rtc_settings')->insert(['singleton' => true, 'default_channel' => 'link', 'created_at' => $now, 'updated_at' => $now]);
    }

    /**
     * unique(singleton) alone still admits one row with singleton = false beside the real one
     * (RTC05-V01). singleton may therefore only ever be true: a CHECK constraint on MariaDB and
     * MySQL, and triggers on SQLite, which cannot add a CHECK to an existing table. Both go
     * with the table on rollback.
     */
    private function allowOnlyTheSingletonValue(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::statement('CREATE TRIGGER rtc_settings_singleton_'.strtolower($event).' BEFORE '.$event.' ON rtc_settings'
                    .' WHEN NEW.singleton IS NOT 1 BEGIN SELECT RAISE(ABORT, \'rtc_settings holds a single row: singleton must be true.\'); END');
            }

            return;
        }

        DB::statement('ALTER TABLE rtc_settings ADD CONSTRAINT rtc_settings_singleton_true CHECK (singleton = 1)');
    }

    /**
     * Refused before any change while RTC data would be lost (RTC05-V04).
     */
    public function down(): void
    {
        RtcRollbackGuard::assertRollbackAllowed();

        Schema::dropIfExists('rtc_settings');
        // The last RTC table is gone: the setting lock of the rollback ends (V04-C04).
        RtcRollbackGuard::release();
    }
};
