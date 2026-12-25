<?php

use Illuminate\Support\Facades\Schedule;

// Commands live in app/Console/Commands:
//   app:create-admin   a system administrator of the central panel
//   tenants:create     a new community
//   tenants:migrate    update the tables of every community
//   tenants:backup     save a copy of the database of every community
//   demo:fill          invented families for trying the system (never on a live server)

// The server's cron runs "php artisan schedule:run" every minute.
Schedule::command('tenants:backup')->dailyAt('01:30')->timezone('Asia/Kabul');
