<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Submit and grade CBT attempts whose time has run out, even if the student never comes back.
Schedule::command('cbt:finalize-expired')->everyMinute()->withoutOverlapping();
