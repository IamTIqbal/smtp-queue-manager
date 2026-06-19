<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('email:retry-failed')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('email:prune --days=90 --force')->daily()->at('03:00');
Schedule::command('queue:prune-failed --hours=168')->weekly();
