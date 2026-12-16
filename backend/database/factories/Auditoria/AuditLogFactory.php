<?php

declare(strict_types=1);

namespace Database\Factories\Auditoria;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<AuditLog> */
class AuditLogFactory extends Factory
{
    protected $model = AuditLog::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'correlation_id' => (string) Str::uuid(),
            'usuario_id' => null,
            'rol_snapshot' => 'cajero',
            'modulo' => 'seguridad',
            'accion' => 'login',
            'paso' => 'autenticacion',
            'estado' => EstadoAuditLog::Ok,
            'payload' => ['origen' => 'test'],
            'ip_address' => '127.0.0.1',
        ];
    }
}
