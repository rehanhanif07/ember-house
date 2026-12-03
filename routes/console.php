<?php

use App\Models\ContactMessage;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Contact messages go after 2 years, as the privacy policy says.
Schedule::command('model:prune', ['--model' => [ContactMessage::class]])->daily();

Schedule::command('ember:loyalty-daily')->dailyAt('09:00')->timezone(config('ember.timezone'));
