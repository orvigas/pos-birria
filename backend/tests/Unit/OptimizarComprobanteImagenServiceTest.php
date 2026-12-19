<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\WhatsApp\Services\OptimizarComprobanteImagenService;
use PHPUnit\Framework\TestCase;

class OptimizarComprobanteImagenServiceTest extends TestCase
{
    public function test_preserva_pdf_sin_modificar(): void
    {
        $service = new OptimizarComprobanteImagenService;
        $pdfBytes = '%PDF-1.4 contenido de prueba del comprobante bancario';

        $res = $service->optimizar($pdfBytes, 'application/pdf', 'pdf');

        $this->assertFalse($res['optimizada']);
        $this->assertSame('application/pdf', $res['mime_type']);
        $this->assertSame('pdf', $res['extension']);
        $this->assertSame($pdfBytes, $res['bytes']);
    }

    public function test_optimiza_imagen_grande_redimensionando_y_reduciendo_peso(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('Extensión GD no disponible en este entorno.');
        }

        // Generar PNG grande (2200x1200) con ruido visual y texto simulado para pesar bastante como PNG
        $img = imagecreatetruecolor(2200, 1200);
        $this->assertNotFalse($img);
        for ($y = 0; $y < 1200; $y += 4) {
            for ($x = 0; $x < 2200; $x += 8) {
                $color = imagecolorallocate($img, ($x * 7) % 255, ($y * 5) % 255, (($x + $y) * 3) % 255);
                if ($color !== false) {
                    imagefilledrectangle($img, $x, $y, $x + 7, $y + 3, $color);
                }
            }
        }
        ob_start();
        imagepng($img, null, 0);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($img);

        $service = new OptimizarComprobanteImagenService;
        $res = $service->optimizar($pngBytes, 'image/png', 'png');

        $this->assertTrue($res['optimizada']);
        $this->assertLessThan(strlen($pngBytes), $res['size']);
        $this->assertContains($res['mime_type'], ['image/webp', 'image/jpeg']);

        $decoded = imagecreatefromstring($res['bytes']);
        $this->assertNotFalse($decoded);
        $this->assertLessThanOrEqual(1600, max(imagesx($decoded), imagesy($decoded)));
        imagedestroy($decoded);
    }
}
