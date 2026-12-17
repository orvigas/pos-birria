<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Models\Imagen;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use App\Support\Http\PaginationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final readonly class ImagenController
{
    public function index(Request $request): JsonResponse
    {
        $this->ensureCanManage($request);

        $perPage = PaginationHelper::resolvePerPage($request);
        $paginator = Imagen::query()
            ->orderByDesc('creado_en')
            ->paginate($perPage);

        $items = array_map(static fn (Imagen $img): array => [
            'id' => $img->id,
            'url' => $img->urlPublica(),
            'nombre_original' => $img->nombre_original,
            'mime_type' => $img->mime_type,
            'tamano_bytes' => $img->tamano_bytes,
            'ancho_px' => $img->ancho_px,
            'alto_px' => $img->alto_px,
            'texto_alternativo' => $img->texto_alternativo,
        ], $paginator->items());

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureCanManage($request);

        $request->validate([
            'archivo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
            'texto_alternativo' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var UploadedFile $archivo */
        $archivo = $request->file('archivo');
        $imagen = self::guardarArchivo($archivo, $request->filled('texto_alternativo') ? (string) $request->input('texto_alternativo') : null);

        CatalogoCacheVersion::bump();

        return response()->json([
            'data' => [
                'id' => $imagen->id,
                'url' => $imagen->urlPublica(),
                'mime_type' => $imagen->mime_type,
                'tamano_bytes' => $imagen->tamano_bytes,
                'ancho_px' => $imagen->ancho_px,
                'alto_px' => $imagen->alto_px,
                'texto_alternativo' => $imagen->texto_alternativo,
            ],
        ], 201);
    }

    public function destroy(Request $request, Imagen $imagen): Response
    {
        $this->ensureCanManage($request);

        DB::transaction(static function () use ($imagen): void {
            // Productos afectados donde esta imagen era principal
            $productosConPrincipal = DB::table('catalogo.producto_imagenes')
                ->where('imagen_id', $imagen->id)
                ->where('es_principal', true)
                ->pluck('producto_id')
                ->all();

            // Desvincular pivotes antes del soft delete para liberar ux_catalogo_producto_imagenes_principal
            DB::table('catalogo.producto_imagenes')
                ->where('imagen_id', $imagen->id)
                ->delete();

            // Promover la siguiente imagen activa por orden_display en cada producto afectado
            foreach ($productosConPrincipal as $productoId) {
                $siguiente = DB::table('catalogo.producto_imagenes')
                    ->where('producto_id', $productoId)
                    ->orderBy('orden_display')
                    ->orderBy('imagen_id')
                    ->first();

                if ($siguiente !== null) {
                    DB::table('catalogo.producto_imagenes')
                        ->where('producto_id', $productoId)
                        ->where('imagen_id', $siguiente->imagen_id)
                        ->update(['es_principal' => true, 'actualizado_en' => now()]);
                }
            }

            $imagen->delete();
        });

        CatalogoCacheVersion::bump();

        return response()->noContent();
    }

    public static function guardarArchivo(UploadedFile $archivo, ?string $textoAlternativo = null): Imagen
    {
        $mime = (string) $archivo->getMimeType();
        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
            default => throw new DomainProblemException(422, 'MIME_NO_PERMITIDO', 'Tipo de imagen no permitido.'),
        };

        $subDir = 'productos/'.now()->format('Y/m');
        $nombreArchivo = Str::uuid().'.'.$ext;
        $ruta = $subDir.'/'.$nombreArchivo;

        Storage::disk('public')->putFileAs($subDir, $archivo, $nombreArchivo);

        $realPath = $archivo->getRealPath();
        $dim = $realPath !== false ? @getimagesize($realPath) : false;
        $hash = $realPath !== false ? hash_file('sha256', $realPath) : null;

        return Imagen::query()->create([
            'disco' => 'public',
            'ruta' => $ruta,
            'nombre_original' => $archivo->getClientOriginalName(),
            'mime_type' => $mime,
            'tamano_bytes' => max(1, (int) $archivo->getSize()),
            'ancho_px' => is_array($dim) && $dim[0] > 0 ? $dim[0] : null,
            'alto_px' => is_array($dim) && $dim[1] > 0 ? $dim[1] : null,
            'texto_alternativo' => $textoAlternativo,
            'hash_sha256' => is_string($hash) ? $hash : null,
        ]);
    }

    private function ensureCanManage(Request $request): void
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.gestionar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para gestionar imágenes del catálogo.');
        }
    }
}
