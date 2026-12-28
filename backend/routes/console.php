<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('pos:purgar-comprobantes')
    ->weekly()
    ->sundays()
    ->at('04:00')
    ->timezone('America/Mexico_City');

Schedule::command('pos:procesar-outbox-inventario --limit=100')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('pos:resetear-agotados')
    ->dailyAt('05:00')
    ->timezone('America/Mexico_City');

Schedule::command('pos:cerrar-handoffs-expirados')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('pos:expirar-ordenes-whatsapp')
    ->everyMinute()
    ->withoutOverlapping();
