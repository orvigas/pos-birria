<?php

declare(strict_types=1);

namespace App\Modules\Marketing\Services;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Marketing\Models\CampanaPromocional;
use App\Modules\Marketing\Models\ClienteClub;
use App\Modules\Marketing\Models\Cupon;
use App\Support\Exceptions\DomainProblemException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class CuponService
{
    public function consumoMinimoParaHoy(CampanaPromocional $campana): float
    {
        $ahora = Carbon::now('America/Mexico_City');
        if ($ahora->isWeekend()) {
            return (float) $campana->consumo_minimo_fin_semana_mxn;
        }

        return (float) $campana->consumo_minimo_entre_semana_mxn;
    }

    /**
     * Valida un cupón contra el subtotal de los ítems normales (sin el producto regalo).
     * Debe ejecutarse dentro de una transacción cuando se vaya a reservar.
     *
     * @return array{cupon: Cupon, campana: CampanaPromocional, producto: Producto, descuento_mxn: float, consumo_minimo_mxn: float}
     */
    public function validarParaOrden(string $codigo, float $subtotalSinRegalo, bool $bloquear = true): array
    {
        $codigoNorm = $this->normalizarCodigo($codigo);
        if ($codigoNorm === '') {
            throw new DomainProblemException(422, 'CUPON_INVALIDO', 'El código de cupón es obligatorio.');
        }

        $query = Cupon::query()
            ->with(['campana', 'productoRegalo'])
            ->where('codigo', $codigoNorm);

        if ($bloquear) {
            $query->lockForUpdate();
        }

        /** @var ?Cupon $cupon */
        $cupon = $query->first();

        if ($cupon === null) {
            throw new DomainProblemException(404, 'CUPON_NO_ENCONTRADO', 'No encontramos ningún cupón con ese código.');
        }

        if ($cupon->estado === Cupon::ESTADO_CANJEADO) {
            throw new DomainProblemException(409, 'CUPON_YA_CANJEADO', 'Este cupón ya fue canjeado anteriormente.');
        }

        if ($cupon->estado === Cupon::ESTADO_RESERVADO) {
            throw new DomainProblemException(409, 'CUPON_RESERVADO', 'Este cupón ya está reservado en otra orden.');
        }

        if ($cupon->estado !== Cupon::ESTADO_EMITIDO) {
            throw new DomainProblemException(409, 'CUPON_NO_DISPONIBLE', 'Este cupón ya no está disponible.');
        }

        $ahora = Carbon::now('America/Mexico_City');
        if ($cupon->expira_en !== null && $cupon->expira_en->lt($ahora)) {
            throw new DomainProblemException(409, 'CUPON_EXPIRADO', 'Este cupón ya expiró.');
        }

        $campana = $cupon->campana;
        if (! $campana->activo) {
            throw new DomainProblemException(409, 'CAMPANA_INACTIVA', 'La campaña de este cupón se encuentra pausada.');
        }

        if ($campana->inicia_en !== null && $campana->inicia_en->gt($ahora)) {
            throw new DomainProblemException(409, 'CAMPANA_NO_INICIADA', 'La campaña de este cupón aún no inicia.');
        }

        if ($campana->termina_en !== null && $campana->termina_en->lt($ahora)) {
            throw new DomainProblemException(409, 'CAMPANA_TERMINADA', 'La campaña de este cupón ya terminó.');
        }

        if ($campana->tope_canjes !== null && $campana->canjes_realizados >= $campana->tope_canjes) {
            throw new DomainProblemException(409, 'CAMPANA_AGOTADA', 'La campaña ya alcanzó su límite de canjes.');
        }

        $consumoMinimo = $this->consumoMinimoParaHoy($campana);
        if ($subtotalSinRegalo + 0.0001 < $consumoMinimo) {
            $minTexto = number_format($consumoMinimo, 2, '.', '');
            throw new DomainProblemException(
                422,
                'CONSUMO_MINIMO_NO_ALCANZADO',
                "Este cupón requiere un consumo mínimo de \${$minTexto} MXN (sin incluir el regalo).",
            );
        }

        $producto = $cupon->productoRegalo;
        if (! $producto->activo) {
            throw new DomainProblemException(409, 'PRODUCTO_REGALO_INACTIVO', 'El producto regalo de este cupón no está disponible.');
        }

        if ($producto->agotado_hoy) {
            throw new DomainProblemException(409, 'PRODUCTO_REGALO_AGOTADO', 'El producto regalo de este cupón está agotado por hoy.');
        }

        $descuentoMxn = round((float) $producto->precio_base_mxn, 2);

        return [
            'cupon' => $cupon,
            'campana' => $campana,
            'producto' => $producto,
            'descuento_mxn' => $descuentoMxn,
            'consumo_minimo_mxn' => $consumoMinimo,
        ];
    }

    public function reservarEnOrden(Cupon $cupon, int $ordenId, float $descuentoMxn): void
    {
        $cupon->update([
            'estado' => Cupon::ESTADO_RESERVADO,
            'orden_id' => $ordenId,
            'descuento_aplicado_mxn' => number_format($descuentoMxn, 2, '.', ''),
            'reservado_en' => now(),
        ]);
    }

    public function confirmarCanjePorOrden(int $ordenId): void
    {
        /** @var ?Cupon $cupon */
        $cupon = Cupon::query()
            ->with('campana')
            ->where('orden_id', $ordenId)
            ->where('estado', Cupon::ESTADO_RESERVADO)
            ->lockForUpdate()
            ->first();

        if ($cupon === null) {
            return;
        }

        $cupon->update([
            'estado' => Cupon::ESTADO_CANJEADO,
            'canjeado_en' => now(),
        ]);

        /** @var CampanaPromocional $campana */
        $campana = CampanaPromocional::query()
            ->lockForUpdate()
            ->findOrFail($cupon->campana_id);

        $campana->increment('canjes_realizados');

        if (
            $campana->tipo === CampanaPromocional::TIPO_REFERIDO_AMIGO
            && $cupon->referido_por_cliente_id !== null
        ) {
            $this->emitirPremioReferente($cupon->referido_por_cliente_id);
        }
    }

    /** Cupón reservado (aún sin canjear) en la orden. Debe llamarse dentro de una transacción. */
    public function reservadoEnOrden(int $ordenId): ?Cupon
    {
        return Cupon::query()
            ->with('campana')
            ->where('orden_id', $ordenId)
            ->where('estado', Cupon::ESTADO_RESERVADO)
            ->lockForUpdate()
            ->first();
    }

    public function liberarPorOrden(int $ordenId): void
    {
        /** @var ?Cupon $cupon */
        $cupon = Cupon::query()
            ->where('orden_id', $ordenId)
            ->where('estado', Cupon::ESTADO_RESERVADO)
            ->lockForUpdate()
            ->first();

        if ($cupon === null) {
            return;
        }

        $cupon->update([
            'estado' => Cupon::ESTADO_EMITIDO,
            'orden_id' => null,
            'reservado_en' => null,
            'descuento_aplicado_mxn' => null,
        ]);
    }

    /**
     * Registra al cliente en el Club Birriero y emite 1 cupón BIENVENIDA_CLUB de por vida.
     *
     * @return array{cupon: ?Cupon, cliente: ClienteClub, ya_existia: bool, campana: ?CampanaPromocional}
     */
    public function emitirCuponClub(string $waId, ?string $nombre = null): array
    {
        return DB::transaction(function () use ($waId, $nombre): array {
            $cliente = $this->obtenerOCrearCodigoReferido($waId, $nombre);

            /** @var ?CampanaPromocional $campana */
            $campana = CampanaPromocional::query()
                ->with('productoRegalo')
                ->where('tipo', CampanaPromocional::TIPO_BIENVENIDA_CLUB)
                ->where('activo', true)
                ->orderBy('id')
                ->first();

            if ($campana === null) {
                return [
                    'cupon' => null,
                    'cliente' => $cliente,
                    'ya_existia' => false,
                    'campana' => null,
                ];
            }

            /** @var ?Cupon $existente */
            $existente = Cupon::query()
                ->with(['campana', 'productoRegalo'])
                ->where('campana_id', $campana->id)
                ->where('cliente_club_id', $cliente->id)
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                return [
                    'cupon' => $existente,
                    'cliente' => $cliente,
                    'ya_existia' => true,
                    'campana' => $campana,
                ];
            }

            $consumoMinimo = $this->consumoMinimoParaHoy($campana);
            $cupon = Cupon::query()->create([
                'codigo' => $this->generarCodigoUnico('CLUB'),
                'campana_id' => $campana->id,
                'cliente_club_id' => $cliente->id,
                'producto_regalo_id' => $campana->producto_regalo_id,
                'estado' => Cupon::ESTADO_EMITIDO,
                'consumo_minimo_mxn' => number_format($consumoMinimo, 2, '.', ''),
                'expira_en' => Carbon::now('America/Mexico_City')->addDays(max(1, $campana->vigencia_dias_cupon)),
            ]);

            $cupon->load(['campana', 'productoRegalo']);

            return [
                'cupon' => $cupon,
                'cliente' => $cliente,
                'ya_existia' => false,
                'campana' => $campana,
            ];
        });
    }

    public function obtenerOCrearCodigoReferido(string $waId, ?string $nombre = null): ClienteClub
    {
        $waIdLimpio = trim($waId);

        /** @var ?ClienteClub $existente */
        $existente = ClienteClub::query()->where('wa_id', $waIdLimpio)->first();
        if ($existente !== null) {
            if ($nombre !== null && trim($nombre) !== '' && ($existente->nombre === null || $existente->nombre === '')) {
                $existente->update(['nombre' => mb_substr(trim($nombre), 0, 120)]);
            }

            return $existente;
        }

        return ClienteClub::query()->create([
            'wa_id' => $waIdLimpio,
            'nombre' => $nombre !== null && trim($nombre) !== '' ? mb_substr(trim($nombre), 0, 120) : null,
            'codigo_referido' => $this->generarCodigoReferidoUnico(),
            'opt_in_en' => now(),
        ]);
    }

    /**
     * @return Collection<int, Cupon>
     */
    public function listarCuponesCliente(string $waId): Collection
    {
        $waIdLimpio = trim($waId);

        return Cupon::query()
            ->with(['campana', 'productoRegalo'])
            ->whereHas('clienteClub', static fn ($q) => $q->where('wa_id', $waIdLimpio))
            ->whereIn('estado', [Cupon::ESTADO_EMITIDO, Cupon::ESTADO_RESERVADO])
            ->orderByDesc('id')
            ->get();
    }

    public function emitirCuponManual(
        CampanaPromocional $campana,
        ?int $diasVigencia = null,
        ?int $clienteClubId = null,
        ?int $referidoPorClienteId = null,
    ): Cupon {
        $dias = $diasVigencia !== null && $diasVigencia > 0
            ? $diasVigencia
            : max(1, $campana->vigencia_dias_cupon);

        $prefijo = match ($campana->tipo) {
            CampanaPromocional::TIPO_BIENVENIDA_CLUB => 'CLUB',
            CampanaPromocional::TIPO_REFERIDO_AMIGO => 'AMIGO',
            CampanaPromocional::TIPO_REFERIDO_PREMIO => 'PREMIO',
            default => 'FB',
        };

        $consumoMinimo = $this->consumoMinimoParaHoy($campana);

        $cupon = Cupon::query()->create([
            'codigo' => $this->generarCodigoUnico($prefijo),
            'campana_id' => $campana->id,
            'cliente_club_id' => $clienteClubId,
            'producto_regalo_id' => $campana->producto_regalo_id,
            'estado' => Cupon::ESTADO_EMITIDO,
            'consumo_minimo_mxn' => number_format($consumoMinimo, 2, '.', ''),
            'referido_por_cliente_id' => $referidoPorClienteId,
            'expira_en' => Carbon::now('America/Mexico_City')->addDays($dias),
        ]);

        return $cupon->load(['campana', 'productoRegalo']);
    }

    private function emitirPremioReferente(int $referenteClienteId): void
    {
        /** @var ?CampanaPromocional $campanaPremio */
        $campanaPremio = CampanaPromocional::query()
            ->where('tipo', CampanaPromocional::TIPO_REFERIDO_PREMIO)
            ->where('activo', true)
            ->orderBy('id')
            ->first();

        if ($campanaPremio === null) {
            return;
        }

        if ($campanaPremio->tope_mensual_por_cliente !== null) {
            $inicioMes = Carbon::now('America/Mexico_City')->startOfMonth();
            $finMes = Carbon::now('America/Mexico_City')->endOfMonth();

            $emitidosMes = Cupon::query()
                ->where('campana_id', $campanaPremio->id)
                ->where('cliente_club_id', $referenteClienteId)
                ->whereBetween('created_at', [$inicioMes, $finMes])
                ->count();

            if ($emitidosMes >= $campanaPremio->tope_mensual_por_cliente) {
                return;
            }
        }

        $this->emitirCuponManual(
            campana: $campanaPremio,
            diasVigencia: $campanaPremio->vigencia_dias_cupon,
            clienteClubId: $referenteClienteId,
        );
    }

    private function normalizarCodigo(string $codigo): string
    {
        return strtoupper(trim($codigo));
    }

    private function generarCodigoUnico(string $prefijo): string
    {
        for ($i = 0; $i < 10; $i++) {
            $candidato = sprintf('%s-%s', strtoupper($prefijo), strtoupper(Str::random(4)));
            if (! Cupon::query()->where('codigo', $candidato)->exists()) {
                return $candidato;
            }
        }

        return sprintf('%s-%s', strtoupper($prefijo), strtoupper(Str::random(6)));
    }

    private function generarCodigoReferidoUnico(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $candidato = 'MUNECO-'.strtoupper(Str::random(4));
            if (! ClienteClub::query()->where('codigo_referido', $candidato)->exists()) {
                return $candidato;
            }
        }

        return 'MUNECO-'.strtoupper(Str::random(6));
    }
}
