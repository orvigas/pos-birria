<?php

declare(strict_types=1);

namespace App\Modules\Meta\Jobs;

use App\Modules\Meta\Actions\PublicarFacebookAction;
use App\Modules\Meta\Models\PublicacionFacebook;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

class PublicarFacebookJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(
        public readonly int $publicacionId,
    ) {
        $this->onQueue('default');
    }

    public function handle(PublicarFacebookAction $action): void
    {
        $publicacion = PublicacionFacebook::query()->find($this->publicacionId);

        if ($publicacion === null) {
            return;
        }

        if (in_array($publicacion->estado, [
            PublicacionFacebook::ESTADO_PUBLICADA,
            PublicacionFacebook::ESTADO_PROGRAMADA,
        ], true)) {
            return;
        }

        try {
            $action->ejecutar(
                mensaje: $publicacion->mensaje,
                imagenUrl: $publicacion->imagen_url,
                usuarioId: $publicacion->usuario_id,
                productoId: $publicacion->producto_id,
                programarPara: $publicacion->programado_para,
                registroExistente: $publicacion,
            );
        } catch (DomainProblemException $e) {
            if ($e->status === 422) {
                $this->fail($e);

                return;
            }

            throw $e;
        }
    }
}
