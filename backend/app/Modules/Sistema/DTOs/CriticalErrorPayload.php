<?php

declare(strict_types=1);

namespace App\Modules\Sistema\DTOs;

final readonly class CriticalErrorPayload
{
    /**
     * @param  list<string>  $stackFrames
     * @param  array<string, scalar|null>  $contextoSeguro
     */
    public function __construct(
        public string $origen,
        public string $entorno,
        public string $ocurridoEn,
        public string $correlationId,
        public string $huella,
        public string $clase,
        public string $mensaje,
        public string $archivo,
        public int $linea,
        public ?string $rutaOMetodo,
        public ?string $usuarioResumen,
        public array $stackFrames = [],
        public array $contextoSeguro = [],
    ) {}

    public static function sanitizeText(string $text, int $maxLength = 1000): string
    {
        $patterns = [
            // Bearer tokens (JWT, OAuth y Laravel Sanctum "{id}|{token}")
            '/Bearer\s+[A-Za-z0-9\|\-\._~\+\/]+=*/i' => 'Bearer [REDACTED]',
            // Secretos entre comillas en JSON o key="value" / key='value'
            '/((?:["\'])?(?:password|password_hash|pin|pin_hash|token|access_token|secret|authorization|cookie|set-cookie|api_key)(?:["\'])?\s*[=:]\s*)(["\'])([^"\']+)\2/i' => '$1$2[REDACTED]$2',
            // Secretos sin comillas key=value / key: value
            '/((?:password|password_hash|pin|pin_hash|token|access_token|secret|authorization|cookie|set-cookie|api_key)\s*[=:]\s*)([^\s,&;\'"{}\[\]]+)/i' => '$1[REDACTED]',
        ];

        $sanitized = preg_replace(array_keys($patterns), array_values($patterns), $text);
        $clean = is_string($sanitized) ? trim($sanitized) : trim($text);

        if (mb_strlen($clean) > $maxLength) {
            return mb_substr($clean, 0, $maxLength).'…';
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, scalar|null>
     */
    public static function sanitizeContext(array $context): array
    {
        $forbiddenKeys = [
            'password',
            'password_hash',
            'password_confirmation',
            'pin',
            'pin_hash',
            'token',
            'access_token',
            'authorization',
            'cookie',
            'cookies',
            'secret',
            'api_key',
            'body',
            'headers',
        ];

        $safe = [];
        foreach ($context as $key => $value) {
            $lowerKey = mb_strtolower($key);
            $isForbidden = false;
            foreach ($forbiddenKeys as $forbidden) {
                if (str_contains($lowerKey, $forbidden)) {
                    $isForbidden = true;
                    break;
                }
            }
            if ($isForbidden) {
                continue;
            }

            if (is_string($value)) {
                $safe[$key] = self::sanitizeText($value, 300);
            } elseif (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }
}
