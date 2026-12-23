<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\WhatsApp\Services\Nlu\WhatsAppIntentClassifier;
use App\Modules\WhatsApp\Services\QuickOrderParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NluCapaPhpTest extends TestCase
{
    private const QUESO = ['id' => 7, 'nombre' => 'Extra de queso', 'precio_extra_mxn' => '5.00'];

    /** @return list<array<string, mixed>> */
    private function catalog(): array
    {
        $p = static fn (int $id, string $nombre, array $mods = []): array => [
            'num' => $id, 'producto_id' => $id, 'menu_id' => 1, 'nombre' => $nombre,
            'precio_mxn' => '30.00', 'es_combo' => false, 'modificadores' => $mods,
        ];

        return [
            // Va primero: sin "de queso" en la frase, ganaría el empate entre molotes
            $p(8, 'Molote de Setas', [self::QUESO]),
            $p(1, 'Taco de Birria'),
            $p(2, 'Refresco'),
            $p(3, 'Molote de Rajas con Queso', [self::QUESO]),
            $p(4, 'Molote de Queso', [self::QUESO]),
            $p(5, 'Birria 1/2 Kilo'),
            $p(6, 'Molote de Chicharrón Prensado', [self::QUESO]),
        ];
    }

    /** @return array<string, int> */
    private function sinonimos(): array
    {
        return ['chesco' => 2, 'coca' => 2, 'medio kilo' => 5, 'chicharron' => 6];
    }

    /** @return array<string, mixed> */
    private function parse(string $texto): array
    {
        return (new QuickOrderParser)->parse($texto, $this->catalog(), $this->sinonimos());
    }

    public function test_sinonimos_y_errores_de_escritura(): void
    {
        $r = $this->parse('dos chescos, medio kilo de birria y 1 molote de chicharron');
        $this->assertSame([2, 5, 6], array_column($r['matched'], 'producto_id'));
        $this->assertSame([2, 1, 1], array_column($r['matched'], 'cantidad'));
        $this->assertSame([], $r['unmatched']);

        $this->assertSame([1], array_column($this->parse('3 tcaos de birira')['matched'], 'producto_id'));
    }

    public function test_extra_de_queso_solo_por_frase_explicita(): void
    {
        $r = $this->parse('1 molote de rajas con queso');
        $this->assertSame([], $r['matched'][0]['modificadores']);

        foreach (['1 molote de queso con extra queso', '1 molote de queso, queso extra', '1 molote de queso y extra de queso'] as $texto) {
            $r = $this->parse($texto);
            $this->assertSame([4], array_column($r['matched'], 'producto_id'), $texto);
            $this->assertSame([7], array_column($r['matched'][0]['modificadores'], 'id'), $texto);
        }

        $r = $this->parse('2 tacos de birria con extra queso');
        $this->assertSame([], $r['matched'][0]['modificadores']);
        $this->assertNotEmpty($r['avisos']);
    }

    public function test_de_queso_extra_conserva_el_molote_de_queso(): void
    {
        $r = $this->parse('1 molote de queso extra');
        $this->assertSame([4], array_column($r['matched'], 'producto_id'));
        $this->assertSame([7], array_column($r['matched'][0]['modificadores'], 'id'));
    }

    public function test_notas_de_cocina_se_adjuntan_al_producto(): void
    {
        $r = $this->parse('2 tacos de birria sin cebolla y sin cilantro, 1 refresco');
        $this->assertSame('sin cebolla, sin cilantro', $r['matched'][0]['notas']);
        $this->assertNull($r['matched'][1]['notas']);

        $this->assertSame('salsa aparte', $this->parse('1 taco de birria, salsa aparte')['matched'][0]['notas']);
    }

    /** @return iterable<array{string, ?string}> */
    public static function frases(): iterable
    {
        yield ['como va mi pedido', 'estatus_pedido'];
        yield ['cuanto falta?', 'estatus_pedido'];
        yield ['a que hora cierran', 'horario_ubicacion'];
        yield ['donde estan ubicados', 'horario_ubicacion'];
        yield ['quita el refresco', 'quitar_item'];
        yield ['ya no quiero el taco', 'quitar_item'];
        yield ['2 tacos sin cebolla', null];
        yield ['2 tacos, a que hora cierran?', null];
    }

    #[DataProvider('frases')]
    public function test_clasifica_intenciones(string $texto, ?string $intent): void
    {
        $this->assertSame($intent, (new WhatsAppIntentClassifier)->classify($texto));
    }
}
