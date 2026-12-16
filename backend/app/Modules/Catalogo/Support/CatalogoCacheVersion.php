<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Support;

use Illuminate\Support\Facades\Cache;

final readonly class CatalogoCacheVersion
{
    private const KEY = 'catalogo:version';

    public static function current(): int
    {
        $value = Cache::get(self::KEY);
        if (! is_numeric($value)) {
            Cache::forever(self::KEY, 1);

            return 1;
        }

        return (int) $value;
    }

    public static function bump(): int
    {
        if (! Cache::has(self::KEY)) {
            Cache::forever(self::KEY, 2);

            return 2;
        }

        $next = Cache::increment(self::KEY);

        return is_numeric($next) ? (int) $next : self::current();
    }
}
