<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('bookings:auto-reject')->daily();
Schedule::command('users:purge-unverified')->hourly();
