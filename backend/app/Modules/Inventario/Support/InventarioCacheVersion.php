<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Support;

use Illuminate\Support\Facades\Cache;

final class InventarioCacheVersion
{
    private const KEY = 'inventario:catalogos:version';

    public static function current(): int
    {
        $val = Cache::get(self::KEY);

        return is_numeric($val) ? (int) $val : 1;
    }

    public static function bump(): int
    {
        $next = self::current() + 1;
        Cache::forever(self::KEY, $next);

        return $next;
    }
}
