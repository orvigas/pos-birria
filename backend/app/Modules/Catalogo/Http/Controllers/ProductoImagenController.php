<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Models\Imagen;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\ProductoImagen;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final readonly class ProductoImagenController
{
    public function index(Request $request, Producto $producto): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar imágenes.');
        }

        return response()->json(['data' => $this->formatearGaleria($producto)]);
    }

    public function store(Request $request, Producto $producto): JsonResponse
    {
        $this->ensureCanManage($request);

        $request->validate([
            'archivo' => ['required_without:imagen_id', 'file', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
            'imagen_id' => ['required_without:archivo', 'integer', Rule::exists(Imagen::class, 'id')->whereNull('eliminado_en')],
            'texto_alternativo' => ['nullable', 'string', 'max:255'],
            'es_principal' => ['nullable', 'boolean'],
            'orden_display' => ['nullable', 'integer', 'min:0'],
        ]);

        DB::transaction(static function () use ($request, $producto): void {
            if ($request->hasFile('archivo')) {
                /** @var UploadedFile $archivo */
                $archivo = $request->file('archivo');
                $alt = $request->filled('texto_alternativo') ? (string) $request->input('texto_alternativo') : $producto->nombre;
                $imagen = ImagenController::guardarArchivo($archivo, $alt);
            } else {
                /** @var Imagen $imagen */
                $imagen = Imagen::query()->findOrFail((int) $request->input('imagen_id'));
            }

            $tienePrincipal = DB::table('catalogo.producto_imagenes')
                ->where('producto_id', $producto->id)
                ->where('es_principal', true)
                ->exists();

            $esPrincipal = $request->has('es_principal')
                ? $request->boolean('es_principal')
                : ! $tienePrincipal;

            if ($esPrincipal) {
                DB::table('catalogo.producto_imagenes')
                    ->where('producto_id', $producto->id)
                    ->where('es_principal', true)
                    ->update(['es_principal' => false, 'actualizado_en' => now()]);
            }

            $orden = $request->has('orden_display')
                ? (int) $request->input('orden_display')
                : (int) DB::table('catalogo.producto_imagenes')->where('producto_id', $producto->id)->count();

            DB::table('catalogo.producto_imagenes')->updateOrInsert(
                ['producto_id' => $producto->id, 'imagen_id' => $imagen->id],
                [
                    'es_principal' => $esPrincipal,
                    'orden_display' => $orden,
                    'creado_en' => now(),
                    'actualizado_en' => now(),
                ],
            );
        });

        CatalogoCacheVersion::bump();

        return response()->json(['data' => $this->formatearGaleria($producto)], 201);
    }

    public function update(Request $request, Producto $producto, Imagen $imagen): JsonResponse
    {
        $this->ensureCanManage($request);

        $request->validate([
            'es_principal' => ['nullable', 'boolean'],
            'orden_display' => ['nullable', 'integer', 'min:0'],
            'texto_alternativo' => ['nullable', 'string', 'max:255'],
        ]);

        $existe = DB::table('catalogo.producto_imagenes')
            ->where('producto_id', $producto->id)
            ->where('imagen_id', $imagen->id)
            ->exists();

        if (! $existe) {
            throw new DomainProblemException(404, 'IMAGEN_NO_ASOCIADA', 'La imagen no pertenece a este producto.');
        }

        DB::transaction(static function () use ($request, $producto, $imagen): void {
            if ($request->boolean('es_principal')) {
                DB::table('catalogo.producto_imagenes')
                    ->where('producto_id', $producto->id)
                    ->where('es_principal', true)
                    ->where('imagen_id', '!=', $imagen->id)
                    ->update(['es_principal' => false, 'actualizado_en' => now()]);

                DB::table('catalogo.producto_imagenes')
                    ->where('producto_id', $producto->id)
                    ->where('imagen_id', $imagen->id)
                    ->update(['es_principal' => true, 'actualizado_en' => now()]);
            }

            if ($request->has('orden_display')) {
                DB::table('catalogo.producto_imagenes')
                    ->where('producto_id', $producto->id)
                    ->where('imagen_id', $imagen->id)
                    ->update(['orden_display' => (int) $request->input('orden_display'), 'actualizado_en' => now()]);
            }

            if ($request->has('texto_alternativo')) {
                $imagen->update(['texto_alternativo' => $request->input('texto_alternativo')]);
            }
        });

        CatalogoCacheVersion::bump();

        return response()->json(['data' => $this->formatearGaleria($producto)]);
    }

    public function destroy(Request $request, Producto $producto, Imagen $imagen): Response
    {
        $this->ensureCanManage($request);

        DB::transaction(static function () use ($producto, $imagen): void {
            $pivote = DB::table('catalogo.producto_imagenes')
                ->where('producto_id', $producto->id)
                ->where('imagen_id', $imagen->id)
                ->first();

            if ($pivote === null) {
                return;
            }

            DB::table('catalogo.producto_imagenes')
                ->where('producto_id', $producto->id)
                ->where('imagen_id', $imagen->id)
                ->delete();

            if ($pivote->es_principal) {
                $siguiente = DB::table('catalogo.producto_imagenes')
                    ->where('producto_id', $producto->id)
                    ->orderBy('orden_display')
                    ->orderBy('imagen_id')
                    ->first();

                if ($siguiente !== null) {
                    DB::table('catalogo.producto_imagenes')
                        ->where('producto_id', $producto->id)
                        ->where('imagen_id', $siguiente->imagen_id)
                        ->update(['es_principal' => true, 'actualizado_en' => now()]);
                }
            }
        });

        CatalogoCacheVersion::bump();

        return response()->noContent();
    }

    /** @return list<array{id: int, url: string, texto_alternativo: ?string, es_principal: bool, orden_display: int}> */
    private function formatearGaleria(Producto $producto): array
    {
        return $producto->imagenes()->get()->map(static function (Imagen $img): array {
            /** @var ProductoImagen $pivot */
            $pivot = $img->pivot;

            return [
                'id' => $img->id,
                'url' => $img->urlPublica(),
                'texto_alternativo' => $img->texto_alternativo,
                'es_principal' => $pivot->es_principal,
                'orden_display' => $pivot->orden_display,
            ];
        })->values()->all();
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
