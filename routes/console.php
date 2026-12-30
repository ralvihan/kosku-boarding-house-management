<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


\Illuminate\Support\Facades\Schedule::command('reminders:due')->dailyAt('08:00')->timezone('Asia/Jakarta');
\Illuminate\Support\Facades\Schedule::command('reports:close')->hourly();
