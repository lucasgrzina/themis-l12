<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Archivado automatico de tramites segun la configuracion de cada area
// (Informes > Tramites historicos > ruedita). Corre todos los dias a las 00:00.
// OJO: en Laravel 12 el schedule se define aca (o en bootstrap/app.php), NO en
// App\Console\Kernel, que esta app ya no usa.
Schedule::command('tramites:archivar-beneficio-acordado')
    ->dailyAt('00:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/archivado-tramites.log'));
