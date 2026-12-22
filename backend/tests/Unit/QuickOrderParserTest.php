<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\WhatsApp\Services\QuickOrderParser;
use PHPUnit\Framework\TestCase;

class QuickOrderParserTest extends TestCase
{
    /** @return list<array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool}> */
    private function catalog(): array
    {
        return [
            ['num' => 1, 'producto_id' => 10, 'menu_id' => 1, 'nombre' => 'Taco de Birria', 'precio_mxn' => '30.00', 'es_combo' => false],
            ['num' => 2, 'producto_id' => 20, 'menu_id' => 1, 'nombre' => 'Agua 1 Litro', 'precio_mxn' => '35.00', 'es_combo' => false],
            ['num' => 3, 'producto_id' => 30, 'menu_id' => 1, 'nombre' => 'Combo Pareja', 'precio_mxn' => '180.00', 'es_combo' => true],
        ];
    }

    public function test_parsea_formatos_numericos_texto_natural_y_no_encontrados(): void
    {
        $parser = new QuickOrderParser;

        $this->assertSame(['matched' => [], 'unmatched' => []], $parser->parse('2 tacos', []));

        // Formato código "1x3, 2 #2"
        $res1 = $parser->parse('1x3, 2 #2', $this->catalog());
        $this->assertCount(2, $res1['matched']);
        $this->assertSame(3, $res1['matched'][0]['cantidad']);
        $this->assertSame(2, $res1['matched'][1]['cantidad']);

        // Prefijo landing + número en español + no encontrado
        $res2 = $parser->parse('Hola, quiero pedir: dos tacos birria y pizza de pepperoni', $this->catalog());
        $this->assertCount(1, $res2['matched']);
        $this->assertSame('Taco de Birria', $res2['matched'][0]['nombre']);
        $this->assertSame(2, $res2['matched'][0]['cantidad']);
        $this->assertCount(1, $res2['unmatched']);

        // Formato "#3" simple
        $res3 = $parser->parse('#3', $this->catalog());
        $this->assertCount(1, $res3['matched']);
        $this->assertTrue($res3['matched'][0]['es_combo']);
    }
}
