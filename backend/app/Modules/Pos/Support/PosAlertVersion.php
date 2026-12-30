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

    public static function handoffKey(): string
    {
        return 'pos:wa:handoff_ver';
    }

    public static function currentHandoff(): int
    {
        $val = Cache::get(self::handoffKey());

        return is_numeric($val) ? (int) $val : 0;
    }

    public static function bumpHandoff(): int
    {
        $key = self::handoffKey();
        if (! Cache::has($key)) {
            Cache::put($key, 1, now()->addHours(24));

            return 1;
        }

        $next = Cache::increment($key);

        return is_int($next) ? $next : 1;
    }

    public static function cajaKey(int $turnoCajaId): string
    {
        return "pos:turno:{$turnoCajaId}:caja_ver";
    }

    public static function currentCaja(int $turnoCajaId): int
    {
        $val = Cache::get(self::cajaKey($turnoCajaId));

        return is_numeric($val) ? (int) $val : 0;
    }

    public static function bumpCaja(int $turnoCajaId): int
    {
        $key = self::cajaKey($turnoCajaId);
        if (! Cache::has($key)) {
            Cache::put($key, 1, now()->addHours(24));

            return 1;
        }

        $next = Cache::increment($key);

        return is_int($next) ? $next : 1;
    }
}
