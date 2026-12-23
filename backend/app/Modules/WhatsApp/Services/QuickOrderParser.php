<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services;

/**
 * @phpstan-type Extra array{id: int, nombre: string, precio_extra_mxn: string}
 * @phpstan-type Entry array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool, modificadores?: list<Extra>}
 * @phpstan-type Matched array{producto_id: int, menu_id: int, nombre: string, precio_mxn: string, cantidad: int, es_combo: bool, modificadores: list<Extra>, notas: ?string}
 */
final readonly class QuickOrderParser
{
    /** Frases de cocina; "con" solo cuenta con un cuantificador, para no partir "Rajas con Queso". */
    private const NOTAS = '/\b(sin\s+.+|con\s+(?:mucha|mucho|poca|poco|todo|salsa|la salsa)\b.*|salsa\s+(?:(?:verde|roja)\s+)?aparte|aparte|bien\s+\S+)$/iu';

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
     * @param  list<Entry>  $catalog
     * @param  array<string, int>  $sinonimos  sinónimo normalizado => producto_id
     * @return array{matched: list<Matched>, unmatched: list<string>, avisos?: list<string>}
     */
    public function parse(string $rawText, array $catalog, array $sinonimos = []): array
    {
        if ($catalog === []) {
            return ['matched' => [], 'unmatched' => []];
        }

        $extras = [];
        foreach ($catalog as $entry) {
            foreach ($entry['modificadores'] ?? [] as $extra) {
                $extras[$extra['id']] = $extra;
            }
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
        $avisos = [];

        foreach ($segments as $seg) {
            $part = trim($seg);
            if ($part === '') {
                continue;
            }

            [$part, $pedidos, $notas] = $this->separarExtrasYNotas($part, $extras);
            if ($part === '') {
                // Solo extras o notas: pertenecen al producto anterior
                if ($matched !== []) {
                    $ultimo = array_key_last($matched);
                    $matched[$ultimo] = $this->decorar($matched[$ultimo], $pedidos, $notas, $byNum, $avisos);
                } else {
                    $unmatched[] = trim($seg);
                }

                continue;
            }

            // 1. Formato código numérico del menú: "1x3", "1 x 3", "#1x3" -> ítem #1, cantidad 3
            if (preg_match('/^#?(\d{1,2})\s*[x*]\s*(\d{1,2})$/i', $part, $m) === 1) {
                $num = (int) $m[1];
                $qty = max(1, min(30, (int) $m[2]));
                if (isset($byNum[$num])) {
                    $matched[] = $this->decorar($this->toMatchedItem($byNum[$num], $qty), $pedidos, $notas, $byNum, $avisos);

                    continue;
                }
            }

            // 2. Formato "3 #1" o "#1" -> cantidad 3 del ítem #1
            if (preg_match('/^(?:(\d{1,2})\s+)?#(\d{1,2})$/', $part, $m) === 1) {
                $qty = $m[1] !== '' ? max(1, min(30, (int) $m[1])) : 1;
                $num = (int) $m[2];
                if (isset($byNum[$num])) {
                    $matched[] = $this->decorar($this->toMatchedItem($byNum[$num], $qty), $pedidos, $notas, $byNum, $avisos);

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

            $best = $this->findBySynonym($query, $catalog, $sinonimos) ?? $this->findBestCatalogMatch($query, $catalog);
            if ($best !== null) {
                $matched[] = $this->decorar($this->toMatchedItem($best, $qty), $pedidos, $notas, $byNum, $avisos);
            } else {
                $unmatched[] = trim($seg);
            }
        }

        return ['matched' => $matched, 'unmatched' => $unmatched] + ($avisos !== [] ? ['avisos' => $avisos] : []);
    }

    /**
     * @param  array<int, Extra>  $extras
     * @return array{string, list<Extra>, ?string} texto restante, extras pedidos y nota
     */
    private function separarExtrasYNotas(string $segmento, array $extras): array
    {
        $pedidos = [];
        foreach ($extras as $extra) {
            $nombre = preg_quote(trim((string) preg_replace('/\b(extra|de)\b/iu', '', $extra['nombre'])), '/');

            // "molote de queso extra": el producto conserva "de queso" y además lleva el extra
            $segmento = (string) preg_replace("/(\\bde\\s+{$nombre})\\s+extra\\b(?!\\s+(?:de\\s+)?{$nombre})/iu", '$1', $segmento, -1, $pegado);
            if ($pegado > 0) {
                $pedidos[] = $extra;
            }
            $patron = stripos($extra['nombre'], 'extra') !== false
                ? "/(?:\bcon\s+)?\b(?:extra\s+(?:de\s+)?{$nombre}|{$nombre}\s+extra)\b/iu"
                : '/(?:\bcon\s+)?\b'.preg_quote($extra['nombre'], '/').'\b/iu';
            $segmento = (string) preg_replace($patron, '', $segmento, -1, $veces);
            if ($veces > 0) {
                $pedidos[] = $extra;
            }
        }

        $nota = null;
        if (preg_match(self::NOTAS, $segmento, $m) === 1) {
            $nota = mb_strtolower(trim($m[1]));
            $segmento = mb_substr($segmento, 0, mb_strlen($segmento) - mb_strlen($m[0]));
        }

        return [trim($segmento), $pedidos, $nota];
    }

    /**
     * @param  Matched  $item
     * @param  list<Extra>  $pedidos
     * @param  array<int, Entry>  $byNum
     * @param  list<string>  $avisos
     * @return Matched
     */
    private function decorar(array $item, array $pedidos, ?string $nota, array $byNum, array &$avisos): array
    {
        $disponibles = [];
        foreach ($byNum as $entry) {
            if ($entry['producto_id'] === $item['producto_id']) {
                $disponibles = array_column($entry['modificadores'] ?? [], 'id');
            }
        }

        foreach ($pedidos as $extra) {
            if (in_array($extra['id'], $disponibles, true)) {
                $item['modificadores'][] = $extra;
            } else {
                $avisos[] = "{$extra['nombre']} no está disponible para {$item['nombre']}";
            }
        }

        if ($nota !== null) {
            $item['notas'] = mb_substr($item['notas'] === null ? $nota : "{$item['notas']}, {$nota}", 0, 200);
        }

        return $item;
    }

    /**
     * El sinónimo gana solo si el resto de la frase no contradice el nombre del producto.
     *
     * @param  list<Entry>  $catalog
     * @param  array<string, int>  $sinonimos
     * @return ?Entry
     */
    private function findBySynonym(string $query, array $catalog, array $sinonimos): ?array
    {
        $consulta = ' '.$this->normalize($query).' ';

        foreach ($sinonimos as $sinonimo => $productoId) {
            $patron = '/ '.preg_quote((string) $sinonimo, '/').'(?:s|es)? /';
            if (preg_match($patron, $consulta) !== 1) {
                continue;
            }
            foreach ($catalog as $entry) {
                if ($entry['producto_id'] !== $productoId) {
                    continue;
                }
                $resto = $this->tokenize(trim((string) preg_replace($patron, ' ', $consulta)));
                if (array_diff($resto, $this->tokenize($this->normalize($entry['nombre']))) === []) {
                    return $entry;
                }
            }
        }

        return null;
    }

    /**
     * @param  Entry  $entry
     * @return Matched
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
            'modificadores' => [],
            'notas' => null,
        ];
    }

    /**
     * @param  list<Entry>  $catalog
     * @return ?Entry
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
                    } elseif (strlen($qt) >= 4 && levenshtein($qt, $nt) <= (strlen($qt) >= 7 ? 2 : 1)) {
                        $bestTokenScore = max($bestTokenScore, 0.8);
                    } elseif (strlen($qt) >= 4 && $this->letrasTranspuestas($qt, $nt)) {
                        $bestTokenScore = max($bestTokenScore, 0.8);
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

    private function letrasTranspuestas(string $a, string $b): bool
    {
        if (strlen($a) !== strlen($b)) {
            return false;
        }
        for ($i = 0; $i < strlen($a) - 1; $i++) {
            $cambiada = $a;
            [$cambiada[$i], $cambiada[$i + 1]] = [$a[$i + 1], $a[$i]];
            if ($cambiada === $b) {
                return true;
            }
        }

        return false;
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
