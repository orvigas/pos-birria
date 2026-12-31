<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Requests;

use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\Mesa;
use App\Modules\Pos\Models\MetodoPago;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CrearOrdenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'canal_venta_id' => ['required', 'integer', Rule::exists(CanalVenta::class, 'id')->whereNull('eliminado_en')],
            'mesa_id' => ['nullable', 'integer', Rule::exists(Mesa::class, 'id')->whereNull('eliminado_en')],
            'referencia_cliente' => ['nullable', 'string', 'max:120'],
            'descuento_mxn' => ['nullable', 'numeric', 'min:0'],
            'cupon_codigo' => ['nullable', 'string', 'max:32'],
            'notas' => ['nullable', 'string', 'max:500'],
            'pin_autorizacion' => ['nullable', 'string', 'min:4', 'max:16'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => ['required', 'integer', Rule::exists(Producto::class, 'id')->whereNull('eliminado_en')],
            'items.*.menu_id' => ['nullable', 'integer', Rule::exists(Menu::class, 'id')->whereNull('eliminado_en')],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.nombre_custom' => ['nullable', 'string', 'max:150'],
            'items.*.precio_unitario_custom_mxn' => ['nullable', 'numeric', 'min:0'],
            'items.*.modificador_ids' => ['nullable', 'array'],
            'items.*.modificador_ids.*' => ['integer', Rule::exists(Modificador::class, 'id')->whereNull('eliminado_en')],
            'items.*.opciones_combo' => ['nullable', 'array'],
            'items.*.opciones_combo.*.grupo_id' => ['required', 'integer'],
            'items.*.opciones_combo.*.producto_id' => ['required', 'integer'],
            'items.*.notas' => ['nullable', 'string', 'max:255'],
            'pagos' => ['nullable', 'array'],
            'pagos.*.metodo_pago_id' => ['required', 'integer', Rule::exists(MetodoPago::class, 'id')->whereNull('eliminado_en')],
            'pagos.*.monto_mxn' => ['required', 'numeric', 'gt:0'],
            'pagos.*.monto_recibido_mxn' => ['nullable', 'numeric', 'gt:0'],
            'pagos.*.propina_mxn' => ['nullable', 'numeric', 'min:0'],
            'pagos.*.referencia' => ['nullable', 'string', 'max:100'],
        ];
    }
}
