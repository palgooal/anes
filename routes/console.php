<?php

use App\Services\Booking\DemoCodeFile;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// REQ-WA-22, PH-WA-7: the daily check of the saved WhatsApp access tokens. Needs the
// scheduler on the server (EXT-WA-06) and a shared cache store with locks.
Schedule::command('whatsapp:check-tokens')->dailyAt('03:17')->withoutOverlapping(30)->onOneServer();

// DEC-AUTH-008: the security log is kept 90 days (reviewable); expired sign-in data goes too.
Schedule::command('security-events:prune')->dailyAt('03:41')->withoutOverlapping(30)->onOneServer();

// Registered for the local fallback demonstration only: a task that runs within the
// minute would keep the production cron busy.
if (app(DemoCodeFile::class)->isEnabled()) {
    Schedule::call(fn () => app(DemoCodeFile::class)->watch())->everyFiveSeconds();
}
