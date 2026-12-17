<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

use Illuminate\Support\Facades\Cache;

final class PosAlertVersion
{
    public static function key(int $turnoCajaId): string
    {
        return "pos:turno:{$turnoCajaId}:wa_ver";
    }

    public static function current(int $turnoCajaId): int
    {
        $val = Cache::get(self::key($turnoCajaId));

        return is_numeric($val) ? (int) $val : 0;
    }

    public static function bump(int $turnoCajaId): int
    {
        $key = self::key($turnoCajaId);
        if (! Cache::has($key)) {
            Cache::put($key, 1, now()->addHours(24));

            return 1;
        }

        $next = Cache::increment($key);

        return is_int($next) ? $next : 1;
    }
}
