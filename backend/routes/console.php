<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('pos:purgar-comprobantes --dias=90')
    ->weekly()
    ->sundays()
    ->at('04:00');

Schedule::command('pos:procesar-outbox-inventario --limit=100')
    ->everyMinute()
    ->withoutOverlapping();
