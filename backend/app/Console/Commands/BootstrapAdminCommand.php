<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class BootstrapAdminCommand extends Command
{
    protected $signature = 'pos:bootstrap-admin';

    protected $description = 'Crea el usuario administrador inicial desde variables de entorno si aún no existe ninguno.';

    public function handle(): int
    {
        $existeAdmin = Usuario::query()
            ->where('activo', true)
            ->role('administrador', 'sanctum')
            ->exists();

        if ($existeAdmin) {
            $this->info('Ya existe al menos un usuario administrador activo; no se realizaron cambios.');

            return self::SUCCESS;
        }

        /** @var string $email */
        $email = trim((string) config('pos.bootstrap_admin.email', ''));
        /** @var string $password */
        $password = (string) config('pos.bootstrap_admin.password', '');
        /** @var string $pin */
        $pin = trim((string) config('pos.bootstrap_admin.pin', ''));
        /** @var string $nombre */
        $nombre = trim((string) config('pos.bootstrap_admin.name', 'Administrador POS'));

        if ($email === '' || $password === '') {
            $this->warn('POS_BOOTSTRAP_ADMIN_EMAIL / POS_BOOTSTRAP_ADMIN_PASSWORD no definidos; omitiendo bootstrap.');

            return self::SUCCESS;
        }

        if (strlen($password) < 12) {
            $this->error('POS_BOOTSTRAP_ADMIN_PASSWORD debe tener al menos 12 caracteres.');

            return self::FAILURE;
        }

        if ($pin !== '' && (strlen($pin) < 4 || strlen($pin) > 16)) {
            $this->error('POS_BOOTSTRAP_ADMIN_PIN debe tener entre 4 y 16 caracteres.');

            return self::FAILURE;
        }

        Usuario::withoutAuditing(static function () use ($email, $password, $pin, $nombre): void {
            $usuario = Usuario::withTrashed()->updateOrCreate(
                ['email' => strtolower($email)],
                [
                    'nombre' => $nombre !== '' ? $nombre : 'Administrador POS',
                    'password_hash' => Hash::make($password),
                    'pin_hash' => $pin !== '' ? Hash::make($pin) : null,
                    'activo' => true,
                ],
            );

            if ($usuario->trashed()) {
                $usuario->restore();
            }

            $usuario->syncRoles(['administrador']);
        });

        $this->info('Usuario administrador inicial creado correctamente.');

        return self::SUCCESS;
    }
}
