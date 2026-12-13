<?php

use Illuminate\Support\Facades\Schedule;

// Safety net for lost webhooks: ask Pixelforge about generations with no news for a while.
Schedule::command('pixelforge:poll')->everyMinute()->withoutOverlapping();
