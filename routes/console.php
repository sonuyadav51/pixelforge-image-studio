<?php

use Illuminate\Support\Facades\Schedule;

// Safety net for lost webhooks: ask Pixelforge about generations with no news for a while.
Schedule::command('pixelforge:poll')->everyMinute()->withoutOverlapping();

// Safety net for image copies (the main path is a job right after each success).
Schedule::command('pixelforge:store-images')->hourly()->withoutOverlapping();

// Uploaded reference images nobody used: deleted after a day.
Schedule::command('pixelforge:prune-uploads')->dailyAt('03:00')->withoutOverlapping();
