<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Http\Controllers;

use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Http\Resources\UsuarioResource;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use App\Support\Http\PaginationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

final readonly class UsuarioController
{
    public function index(Request $request): JsonResponse
    {
        $this->ensureCanManage($request);

        $perPage = PaginationHelper::resolvePerPage($request);
        $paginator = Usuario::query()
            ->with('roles')
            ->orderBy('nombre')
            ->paginate($perPage)
            ->withQueryString();

        $links = [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = UsuarioResource::collection($paginator)->response();

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var array{nombre: string, email: string, password: string, pin?: ?string, roles?: list<string>, rol?: string, activo?: bool} $validated */
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique(Usuario::class, 'email')->whereNull('eliminado_en')],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'pin' => ['nullable', 'string', 'min:4', 'max:16'],
            'roles' => ['required_without:rol', 'array', 'min:1'],
            'roles.*' => ['required', 'string', Rule::in(['administrador', 'gerente', 'cajero', 'repartidor'])],
            'rol' => ['required_without:roles', 'string', Rule::in(['administrador', 'gerente', 'cajero', 'repartidor'])],
            'activo' => ['nullable', 'boolean'],
        ]);

        $usuario = Usuario::query()->create([
            'nombre' => $validated['nombre'],
            'email' => strtolower(trim($validated['email'])),
            'password_hash' => Hash::make($validated['password']),
            'pin_hash' => isset($validated['pin']) && $validated['pin'] !== '' ? Hash::make($validated['pin']) : null,
            'activo' => $validated['activo'] ?? true,
        ]);

        $roles = isset($validated['roles'])
            ? array_values(array_unique($validated['roles']))
            : [(string) $validated['rol']];

        $usuario->syncRoles($roles);
        $usuario->load('roles');

        return (new UsuarioResource($usuario))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, Usuario $usuario): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var array{nombre?: string, email?: string, password?: ?string, pin?: ?string, roles?: list<string>, rol?: string, activo?: bool} $validated */
        $validated = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:150', Rule::unique(Usuario::class, 'email')->ignore($usuario->id)->whereNull('eliminado_en')],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'pin' => ['nullable', 'string', 'min:4', 'max:16'],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['required', 'string', Rule::in(['administrador', 'gerente', 'cajero', 'repartidor'])],
            'rol' => ['sometimes', 'required', 'string', Rule::in(['administrador', 'gerente', 'cajero', 'repartidor'])],
            'activo' => ['nullable', 'boolean'],
        ]);

        $updates = [];
        if (isset($validated['nombre'])) {
            $updates['nombre'] = $validated['nombre'];
        }
        if (isset($validated['email'])) {
            $updates['email'] = strtolower(trim($validated['email']));
        }
        if (array_key_exists('activo', $validated)) {
            $updates['activo'] = $validated['activo'];
        }
        if (isset($validated['password']) && $validated['password'] !== '') {
            $updates['password_hash'] = Hash::make($validated['password']);
        }
        if (isset($validated['pin']) && $validated['pin'] !== '') {
            $updates['pin_hash'] = Hash::make($validated['pin']);
        }
        if ($updates !== []) {
            $usuario->update($updates);
        }
        if (isset($validated['roles'])) {
            $usuario->syncRoles(array_values(array_unique($validated['roles'])));
        } elseif (isset($validated['rol'])) {
            $usuario->syncRoles([$validated['rol']]);
        }

        $usuario->load('roles');

        return (new UsuarioResource($usuario))->response();
    }

    public function destroy(
        Request $request,
        Usuario $usuario,
        VerificarPinAutorizacionAction $verificarPin,
    ): Response {
        $actor = $this->ensureCanManage($request);

        if ($actor->id === $usuario->id) {
            throw new DomainProblemException(
                409,
                'AUTO_ELIMINACION_PROHIBIDA',
                'No puedes eliminar tu propio usuario mientras tienes sesión activa.',
            );
        }

        /** @var array{pin_autorizacion: string} $validated */
        $validated = $request->validate([
            'pin_autorizacion' => ['required', 'string', 'min:4', 'max:16'],
        ]);

        $verificarPin->execute($actor, $validated['pin_autorizacion'], 'eliminar_usuario:'.$usuario->id);

        $usuario->delete();

        return response()->noContent();
    }

    private function ensureCanManage(Request $request): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('seguridad.usuarios.gestionar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para gestionar usuarios.');
        }

        return $usuario;
    }
}
