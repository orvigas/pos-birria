<?php

declare(strict_types=1);

namespace App\Modules\Configuracion\Support;

use Illuminate\Support\Facades\Cache;

final class ConfiguracionCacheVersion
{
    private const KEY = 'configuracion:version';

    public static function current(): int
    {
        $val = Cache::get(self::KEY);

        return is_numeric($val) ? (int) $val : 1;
    }

    public static function bump(): int
    {
        if (! Cache::has(self::KEY)) {
            Cache::put(self::KEY, 2, now()->addDays(30));

            return 2;
        }

        $next = Cache::increment(self::KEY);

        return is_int($next) ? $next : 2;
    }
}
