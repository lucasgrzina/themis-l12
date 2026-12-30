<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Archivado automatico de tramites segun la configuracion de cada area
// (Informes > Tramites historicos > ruedita). Corre todos los dias a la 01:00
// hora de Argentina (apenas arranca el dia nuevo). El servidor y la app estan en
// UTC, por eso se fija la zona horaria explicita: sin ella, dailyAt('01:00') seria
// 01:00 UTC = 22:00 de Argentina del dia anterior.
// OJO: en Laravel 12 el schedule se define aca (o en bootstrap/app.php), NO en
// App\Console\Kernel, que esta app ya no usa.
Schedule::command('tramites:archivar-beneficio-acordado')
    ->timezone('America/Argentina/Buenos_Aires')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/archivado-tramites.log'));
