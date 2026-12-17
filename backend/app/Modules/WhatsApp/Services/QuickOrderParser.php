<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services;

final readonly class QuickOrderParser
{
    /** @var array<string, int> */
    private const SPANISH_NUMBERS = [
        'un' => 1,
        'uno' => 1,
        'una' => 1,
        'dos' => 2,
        'tres' => 3,
        'cuatro' => 4,
        'cinco' => 5,
        'seis' => 6,
        'siete' => 7,
        'ocho' => 8,
        'nueve' => 9,
        'diez' => 10,
    ];

    /** @var list<string> */
    private const STOP_WORDS = ['de', 'del', 'la', 'el', 'los', 'las', 'con', 'en', 'por', 'favor', 'quiero', 'dame', 'me', 'das', 'para', 'orden', 'ordenes'];

    /**
     * @param  list<array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool}>  $catalog
     * @return array{
     *     matched: list<array{producto_id: int, menu_id: int, nombre: string, precio_mxn: string, cantidad: int, es_combo: bool}>,
     *     unmatched: list<string>
     * }
     */
    public function parse(string $rawText, array $catalog): array
    {
        if ($catalog === []) {
            return ['matched' => [], 'unmatched' => []];
        }

        $cleaned = trim($rawText);
        // Quitar prefijo típico de mini-carrito de la landing ("Pedido:" o "Hola, quiero pedir:")
        $cleaned = preg_replace('/^(hola[\s,!.]*)?(quiero\s+pedir|mi\s+pedido|pedido)\s*[:\-]?\s*/iu', '', $cleaned) ?? $cleaned;

        $segments = preg_split('/[,;\n+]+|\s+y\s+/iu', $cleaned) ?: [];

        $byNum = [];
        foreach ($catalog as $entry) {
            $byNum[$entry['num']] = $entry;
        }

        $matched = [];
        $unmatched = [];

        foreach ($segments as $seg) {
            $part = trim($seg);
            if ($part === '') {
                continue;
            }

            // 1. Formato código numérico del menú: "1x3", "1 x 3", "#1x3" -> ítem #1, cantidad 3
            if (preg_match('/^#?(\d{1,2})\s*[x*]\s*(\d{1,2})$/i', $part, $m) === 1) {
                $num = (int) $m[1];
                $qty = max(1, min(30, (int) $m[2]));
                if (isset($byNum[$num])) {
                    $matched[] = [...$this->toMatchedItem($byNum[$num], $qty)];

                    continue;
                }
            }

            // 2. Formato "3 #1" o "#1" -> cantidad 3 del ítem #1
            if (preg_match('/^(?:(\d{1,2})\s+)?#(\d{1,2})$/', $part, $m) === 1) {
                $qty = $m[1] !== '' ? max(1, min(30, (int) $m[1])) : 1;
                $num = (int) $m[2];
                if (isset($byNum[$num])) {
                    $matched[] = [...$this->toMatchedItem($byNum[$num], $qty)];

                    continue;
                }
            }

            // 3. Formato texto natural: "3x Taco de Birria", "3 tacos birria", "dos refrescos"
            $qty = 1;
            $query = $part;

            if (preg_match('/^(\d{1,2})\s*x?\s+(.+)$/iu', $part, $m) === 1) {
                $qty = max(1, min(30, (int) $m[1]));
                $query = trim($m[2]);
            } elseif (preg_match('/^([a-zñáéíóú]+)\s+(.+)$/iu', $part, $m) === 1) {
                $firstWord = $this->normalize($m[1]);
                if (isset(self::SPANISH_NUMBERS[$firstWord])) {
                    $qty = self::SPANISH_NUMBERS[$firstWord];
                    $query = trim($m[2]);
                }
            }

            $best = $this->findBestCatalogMatch($query, $catalog);
            if ($best !== null) {
                $matched[] = $this->toMatchedItem($best, $qty);
            } else {
                $unmatched[] = $part;
            }
        }

        return ['matched' => $matched, 'unmatched' => $unmatched];
    }

    /**
     * @param  array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool}  $entry
     * @return array{producto_id: int, menu_id: int, nombre: string, precio_mxn: string, cantidad: int, es_combo: bool}
     */
    private function toMatchedItem(array $entry, int $cantidad): array
    {
        return [
            'producto_id' => $entry['producto_id'],
            'menu_id' => $entry['menu_id'],
            'nombre' => $entry['nombre'],
            'precio_mxn' => $entry['precio_mxn'],
            'cantidad' => $cantidad,
            'es_combo' => $entry['es_combo'],
        ];
    }

    /**
     * @param  list<array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool}>  $catalog
     * @return ?array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool}
     */
    private function findBestCatalogMatch(string $query, array $catalog): ?array
    {
        $normQuery = $this->normalize($query);
        if ($normQuery === '' || mb_strlen($normQuery) < 3) {
            return null;
        }

        $queryTokens = $this->tokenize($normQuery);
        if ($queryTokens === []) {
            return null;
        }

        $bestEntry = null;
        $bestScore = 0.0;

        foreach ($catalog as $entry) {
            $normName = $this->normalize($entry['nombre']);
            if ($normName === $normQuery) {
                return $entry;
            }

            $nameTokens = $this->tokenize($normName);
            if ($nameTokens === []) {
                continue;
            }

            $hits = 0.0;
            foreach ($queryTokens as $qt) {
                $bestTokenScore = 0.0;
                foreach ($nameTokens as $nt) {
                    if ($qt === $nt) {
                        $bestTokenScore = 1.0;
                        break;
                    }
                    if (str_starts_with($nt, $qt) || str_starts_with($qt, $nt)) {
                        $bestTokenScore = max($bestTokenScore, 0.85);
                    }
                }
                $hits += $bestTokenScore;
            }

            $coverageQuery = $hits / count($queryTokens);
            $coverageName = $hits / count($nameTokens);
            $score = ($coverageQuery * 0.7) + ($coverageName * 0.3);

            if ($coverageQuery >= 0.6 && $score > $bestScore) {
                $bestScore = $score;
                $bestEntry = $entry;
            }
        }

        return $bestScore >= 0.5 ? $bestEntry : null;
    }

    private function normalize(string $text): string
    {
        $lower = mb_strtolower(trim($text));
        $ascii = strtr($lower, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);

        return trim((string) preg_replace('/[^a-z0-9\/\s]/', ' ', $ascii));
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $normalized): array
    {
        $parts = preg_split('/\s+/', $normalized) ?: [];
        $tokens = [];
        foreach ($parts as $p) {
            if ($p === '' || in_array($p, self::STOP_WORDS, true)) {
                continue;
            }
            // Quitar plurales simples en español ("tacos" -> "taco", "molotes" -> "molote")
            if (strlen($p) > 4 && str_ends_with($p, 'es') && ! str_ends_with($p, 'les')) {
                $p = substr($p, 0, -1);
            } elseif (strlen($p) > 3 && str_ends_with($p, 's')) {
                $p = substr($p, 0, -1);
            }
            $tokens[] = $p;
        }

        return $tokens;
    }
}
