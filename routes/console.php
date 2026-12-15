<?php

use Illuminate\Support\Facades\Schedule;

// The housekeeping timetable. The old database ran these as scheduled jobs; here they are
// ordinary commands on a schedule, and every run writes one line to the log so it is easy
// to see they happened.
Schedule::command('kemet:job expire-requests')->everyFiveMinutes();
Schedule::command('kemet:job expire-unpaid')->everyFiveMinutes();
Schedule::command('kemet:job remind')->hourly();
Schedule::command('kemet:job remind-unpaid')->hourly();
Schedule::command('kemet:job close-support')->daily();
