<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services;

final readonly class OptimizarComprobanteImagenService
{
    private const MAX_DIMENSION = 1600;

    private const QUALITY = 82;

    /**
     * Optimiza imágenes de comprobantes (JPEG/PNG/WebP) a WebP calidad 82 y máximo 1600px
     * preservando nitidez de texto pequeño. Mantiene PDFs intactos y nunca infla el tamaño.
     *
     * @return array{bytes: string, mime_type: string, extension: string, size: int, optimizada: bool}
     */
    public function optimizar(string $bytes, string $mimeType, string $extension): array
    {
        $originalSize = strlen($bytes);
        $fallback = [
            'bytes' => $bytes,
            'mime_type' => $mimeType,
            'extension' => $extension,
            'size' => $originalSize,
            'optimizada' => false,
        ];

        if (! str_starts_with($mimeType, 'image/') || ! extension_loaded('gd')) {
            return $fallback;
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return $fallback;
        }

        try {
            $image = $this->corregirOrientacionExif($image, $bytes, $mimeType);

            $width = imagesx($image);
            $height = imagesy($image);

            $maxSide = max($width, $height);
            if ($maxSide > self::MAX_DIMENSION) {
                $ratio = self::MAX_DIMENSION / $maxSide;
                $newWidth = max(1, (int) round($width * $ratio));
                $newHeight = max(1, (int) round($height * $ratio));

                $resized = imagecreatetruecolor($newWidth, $newHeight);
                if ($resized !== false) {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
                    if ($transparent !== false) {
                        imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);
                    }
                    imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                    imagedestroy($image);
                    $image = $resized;
                }
            }

            // Asegurar paleta truecolor para compatibilidad con imagewebp
            if (! imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }

            $encoded = $this->codificar($image);
            if ($encoded === null) {
                return $fallback;
            }

            $newSize = strlen($encoded['bytes']);
            if ($newSize === 0 || $newSize >= $originalSize) {
                return $fallback;
            }

            return [
                'bytes' => $encoded['bytes'],
                'mime_type' => $encoded['mime_type'],
                'extension' => $encoded['extension'],
                'size' => $newSize,
                'optimizada' => true,
            ];
        } finally {
            imagedestroy($image);
        }
    }

    private function corregirOrientacionExif(\GdImage $image, string $bytes, string $mimeType): \GdImage
    {
        if ($mimeType !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            return $image;
        }

        try {
            fwrite($stream, $bytes);
            rewind($stream);
            $exif = @exif_read_data($stream);
        } finally {
            fclose($stream);
        }

        if (! is_array($exif) || ! isset($exif['Orientation']) || ! is_int($exif['Orientation'])) {
            return $image;
        }

        $angle = match ($exif['Orientation']) {
            3 => 180.0,
            6 => -90.0,
            8 => 90.0,
            default => 0.0,
        };

        if ($angle === 0.0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /**
     * @return ?array{bytes: string, mime_type: string, extension: string}
     */
    private function codificar(\GdImage $image): ?array
    {
        if (function_exists('imagewebp')) {
            ob_start();
            $ok = @imagewebp($image, null, self::QUALITY);
            $data = ob_get_clean();
            if ($ok && is_string($data) && $data !== '') {
                return [
                    'bytes' => $data,
                    'mime_type' => 'image/webp',
                    'extension' => 'webp',
                ];
            }
        }

        if (function_exists('imagejpeg')) {
            ob_start();
            $ok = @imagejpeg($image, null, self::QUALITY);
            $data = ob_get_clean();
            if ($ok && is_string($data) && $data !== '') {
                return [
                    'bytes' => $data,
                    'mime_type' => 'image/jpeg',
                    'extension' => 'jpg',
                ];
            }
        }

        return null;
    }
}
