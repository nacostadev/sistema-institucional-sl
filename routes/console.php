<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// R-01 (A.8.13): copia de seguridad diaria de MySQL con copia cifrada fuera del servidor (R-11).
// En el VPS, la tarea programada del servidor (cron) ejecuta cada minuto:
//   * * * * * cd /ruta/del/sistema && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('respaldo:mysql')
    ->dailyAt((string) config('respaldo.hora', '02:00'))
    ->withoutOverlapping()
    ->description('Respaldo diario de MySQL (mysqldump + 7-Zip AES-256)');
