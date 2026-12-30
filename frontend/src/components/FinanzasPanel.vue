<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { AlertTriangle, Wallet } from '@lucide/vue'
import { useAdminStore } from '../stores/admin'
import { useAuthStore } from '../stores/auth'
import { useCajaStore } from '../stores/caja'
import { useFinanzasStore, type GastoItem } from '../stores/finanzas'
import { useInventarioStore } from '../stores/inventario'
import { fechaHoyMexicoCity } from '../utils/fechaMexicoCity'

const auth = useAuthStore()
const caja = useCajaStore()
const admin = useAdminStore()
const inv = useInventarioStore()
const fin = useFinanzasStore()

const modo = ref<'gastos' | 'mermas'>('gastos')
const aviso = ref<string | null>(null)
const hoy = fechaHoyMexicoCity()

// Form Gasto
const gastoId = ref<number | undefined>(undefined)
const gastoFecha = ref(hoy)
const gastoConcepto = ref('')
const gastoCategoriaId = ref<number | null>(null)
const gastoTipoId = ref<number | null>(null)
const gastoPeriodicidadId = ref<number | null>(null)
const gastoMetodoId = ref<number | null>(null)
const gastoMonto = ref('')
const gastoNotas = ref('')
const gastoPagadoDeCaja = ref(false)

// Form Merma
const mermaTipo = ref<'insumo' | 'producto'>('insumo')
const mermaMotivoId = ref<number | null>(null)
const mermaInsumoId = ref<number | null>(null)
const mermaUnidadId = ref<number | null>(null)
const mermaProductoId = ref<number | null>(null)
const mermaCantidad = ref('')
const mermaNotas = ref('')

const puedeGestionar = computed(() => auth.hasPermission('finanzas.gestionar'))
const productosSimples = computed(() => admin.productos.filter((p) => p.tipo === 'simple'))
const unidadesMerma = computed(() => {
  const insumo = inv.insumos.find((i) => i.id === mermaInsumoId.value)
  return insumo ? inv.unidadesCompatiblesPara(insumo.unidad_base_id) : []
})

onMounted(async () => {
  await Promise.all([
    fin.cargarCatalogos(),
    fin.cargarGastos(),
    fin.cargarMermas(),
    inv.cargarCatalogos(),
    inv.cargarInsumos({ per_page: 100 }),
    admin.cargarProductos(),
  ])
  gastoCategoriaId.value = fin.catalogos.gasto_categorias[0]?.id ?? null
  gastoTipoId.value = fin.catalogos.gasto_tipos[0]?.id ?? null
  gastoPeriodicidadId.value = fin.catalogos.periodicidades[0]?.id ?? null
  gastoMetodoId.value = fin.catalogos.metodos_pago[0]?.id ?? null
  mermaMotivoId.value = fin.catalogos.merma_motivos[0]?.id ?? null
  mermaInsumoId.value = inv.insumos[0]?.id ?? null
  mermaUnidadId.value = inv.insumos[0]?.unidad_base_id ?? null
  mermaProductoId.value = productosSimples.value[0]?.id ?? null
})

function onSelectInsumoMerma(): void {
  const insumo = inv.insumos.find((i) => i.id === mermaInsumoId.value)
  mermaUnidadId.value = insumo?.unidad_base_id ?? null
}

function editarGasto(g: GastoItem): void {
  gastoId.value = g.id
  gastoFecha.value = g.fecha
  gastoConcepto.value = g.concepto
  gastoCategoriaId.value = g.categoria_id
  gastoTipoId.value = g.tipo_gasto_id
  gastoPeriodicidadId.value = g.periodicidad_id
  gastoMetodoId.value = g.metodo_pago_id
  gastoMonto.value = g.monto_mxn
  gastoNotas.value = g.notas ?? ''
  gastoPagadoDeCaja.value = false
}

function limpiarGasto(): void {
  gastoId.value = undefined
  gastoFecha.value = hoy
  gastoConcepto.value = ''
  gastoMonto.value = ''
  gastoNotas.value = ''
  gastoPagadoDeCaja.value = false
}

async function submitGasto(): Promise<void> {
  if (
    !gastoConcepto.value.trim() ||
    !gastoMonto.value ||
    !gastoCategoriaId.value ||
    !gastoTipoId.value ||
    !gastoPeriodicidadId.value ||
    !gastoMetodoId.value
  ) {
    return
  }
  aviso.value = null
  try {
    const eraPagadoDeCaja = !gastoId.value && gastoPagadoDeCaja.value
    await fin.guardarGasto({
      id: gastoId.value,
      fecha: gastoFecha.value,
      concepto: gastoConcepto.value.trim(),
      categoria_id: gastoCategoriaId.value,
      tipo_gasto_id: gastoTipoId.value,
      periodicidad_id: gastoPeriodicidadId.value,
      metodo_pago_id: gastoMetodoId.value,
      monto_mxn: gastoMonto.value,
      notas: gastoNotas.value.trim() || undefined,
      pagado_de_caja: eraPagadoDeCaja,
      turno_caja_id: eraPagadoDeCaja ? caja.turnoActivo?.id ?? null : null,
    })
    if (eraPagadoDeCaja) {
      await caja.cargarTurnoActivo()
    }
    aviso.value = gastoId.value ? 'Gasto actualizado.' : 'Gasto registrado correctamente.'
    limpiarGasto()
  } catch {
    // Error en fin.error
  }
}

async function borrarGasto(g: GastoItem): Promise<void> {
  if (!window.confirm(`¿Eliminar el gasto "${g.concepto}"?`)) return
  aviso.value = null
  try {
    await fin.eliminarGasto(g.id)
    aviso.value = 'Gasto eliminado.'
  } catch {
    // Error en fin.error
  }
}

async function submitMerma(): Promise<void> {
  if (!mermaMotivoId.value || !mermaCantidad.value) return
  aviso.value = null
  try {
    const creada = await fin.registrarMerma({
      tipo_origen: mermaTipo.value,
      motivo_id: mermaMotivoId.value,
      insumo_id: mermaTipo.value === 'insumo' ? mermaInsumoId.value : null,
      unidad_id: mermaTipo.value === 'insumo' ? mermaUnidadId.value : null,
      producto_id: mermaTipo.value === 'producto' ? mermaProductoId.value : null,
      cantidad: mermaCantidad.value,
      turno_caja_id: caja.turnoActivo?.id ?? null,
      notas: mermaNotas.value.trim() || undefined,
    })
    aviso.value = `Merma registrada · costo calculado: $${creada.costo_total_mxn} MXN (inventario descontado).`
    mermaCantidad.value = ''
    mermaNotas.value = ''
    await inv.cargarInsumos({ per_page: 100 })
  } catch {
    // Error en fin.error
  }
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="flex gap-2">
        <button
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="modo === 'gastos' ? 'border-birria-dorado bg-birria-dorado/20 text-birria-dorado' : 'border-stone-700 bg-stone-900 text-stone-300'"
          @click="modo = 'gastos'"
        >
          <Wallet class="h-4 w-4 shrink-0" />
          <span>Gastos (${{ fin.totalGastosMxn }})</span>
        </button>
        <button
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="modo === 'mermas' ? 'border-birria-dorado bg-birria-dorado/20 text-birria-dorado' : 'border-stone-700 bg-stone-900 text-stone-300'"
          @click="modo = 'mermas'"
        >
          <AlertTriangle class="h-4 w-4 shrink-0" />
          <span>Mermas (${{ fin.totalMermasMxn }})</span>
        </button>
      </div>
    </div>

    <p v-if="aviso" class="rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">
      {{ aviso }}
    </p>
    <p v-if="fin.error" class="rounded-xl border border-red-800/70 bg-red-950/60 px-4 py-2.5 text-xs text-red-200">
      {{ fin.error }}
    </p>

    <!-- Gastos -->
    <div v-if="modo === 'gastos'" class="grid gap-4 lg:grid-cols-3">
      <form
        v-if="puedeGestionar"
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3"
        @submit.prevent="submitGasto"
      >
        <h3 class="text-sm font-bold text-birria-dorado">
          {{ gastoId ? 'Editar Gasto' : 'Registrar Gasto' }}
        </h3>

        <input
          v-model="gastoConcepto"
          type="text"
          required
          placeholder="Concepto (ej. Tanque de gas LP)"
          class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
        />

        <div class="grid grid-cols-2 gap-2">
          <label class="text-[11px] text-stone-400">
            Fecha
            <input v-model="gastoFecha" type="date" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100" />
          </label>
          <label class="text-[11px] text-stone-400">
            Monto MXN
            <input v-model="gastoMonto" type="number" step="0.01" min="0.01" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100" />
          </label>
        </div>

        <div class="grid grid-cols-2 gap-2">
          <label class="text-[11px] text-stone-400">
            Categoría
            <select v-model="gastoCategoriaId" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100">
              <option v-for="c in fin.catalogos.gasto_categorias" :key="c.id" :value="c.id">{{ c.nombre }}</option>
            </select>
          </label>
          <label class="text-[11px] text-stone-400">
            Tipo
            <select v-model="gastoTipoId" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100">
              <option v-for="t in fin.catalogos.gasto_tipos" :key="t.id" :value="t.id">{{ t.nombre }}</option>
            </select>
          </label>
        </div>

        <div class="grid grid-cols-2 gap-2">
          <label class="text-[11px] text-stone-400">
            Periodicidad
            <select v-model="gastoPeriodicidadId" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100">
              <option v-for="p in fin.catalogos.periodicidades" :key="p.id" :value="p.id">{{ p.nombre }}</option>
            </select>
          </label>
          <label class="text-[11px] text-stone-400">
            Método de pago
            <select v-model="gastoMetodoId" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100">
              <option v-for="mp in fin.catalogos.metodos_pago" :key="mp.id" :value="mp.id">{{ mp.nombre }}</option>
            </select>
          </label>
        </div>

        <label v-if="!gastoId" class="flex items-center gap-2 rounded-xl border border-stone-800 bg-stone-950/70 p-2.5 text-xs text-stone-200 cursor-pointer">
          <input v-model="gastoPagadoDeCaja" type="checkbox" />
          Pagado con efectivo de caja abierta
        </label>

        <input
          v-model="gastoNotas"
          type="text"
          placeholder="Notas (opcional)"
          class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
        />

        <div class="flex gap-2">
          <button type="submit" :disabled="fin.loading" class="min-h-10 flex-1 rounded-xl bg-birria-guinda text-xs font-bold text-amber-100 cursor-pointer disabled:opacity-50">
            {{ gastoId ? 'Actualizar' : 'Guardar Gasto' }}
          </button>
          <button v-if="gastoId" type="button" class="min-h-10 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer" @click="limpiarGasto">
            Cancelar
          </button>
        </div>
      </form>

      <div
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3"
        :class="puedeGestionar ? 'lg:col-span-2' : 'lg:col-span-3'"
      >
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-bold text-stone-100">Historial de Gastos</h3>
          <span class="text-xs font-bold tabular-nums text-amber-300">Total: ${{ fin.totalGastosMxn }} MXN</span>
        </div>

        <div v-if="fin.gastos.length === 0" class="rounded-xl border border-dashed border-stone-800 p-6 text-center text-xs text-stone-500">
          Aún no hay gastos registrados.
        </div>

        <ul v-else class="max-h-[30rem] space-y-2 overflow-y-auto pr-1 text-xs">
          <li v-for="g in fin.gastos" :key="g.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-stone-800 bg-stone-950/80 p-3">
            <div>
              <p class="font-bold text-stone-100">
                {{ g.concepto }}
                <span v-if="g.pagado_de_caja" class="ml-1.5 rounded bg-amber-950 px-1.5 py-0.5 text-[10px] text-amber-300">De caja</span>
              </p>
              <p class="text-[11px] text-stone-400">
                {{ g.fecha }} · {{ g.categoria?.nombre }} · {{ g.tipo_gasto?.nombre }} · {{ g.periodicidad?.nombre }} · {{ g.metodo_pago?.nombre }}
              </p>
            </div>
            <div class="flex items-center gap-2">
              <span class="font-extrabold tabular-nums text-red-300">${{ g.monto_mxn }}</span>
              <button v-if="puedeGestionar && !g.pagado_de_caja" type="button" class="min-h-8 rounded-lg border border-stone-700 px-2 text-[11px] text-stone-200 cursor-pointer" @click="editarGasto(g)">
                Editar
              </button>
              <button v-if="puedeGestionar && !g.pagado_de_caja" type="button" class="min-h-8 rounded-lg border border-red-800/60 px-2 text-[11px] text-red-300 cursor-pointer" @click="borrarGasto(g)">
                Eliminar
              </button>
            </div>
          </li>
        </ul>
      </div>
    </div>

    <!-- Mermas -->
    <div v-else class="grid gap-4 lg:grid-cols-3">
      <form
        v-if="puedeGestionar"
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3"
        @submit.prevent="submitMerma"
      >
        <h3 class="text-sm font-bold text-birria-dorado">Registrar Merma</h3>

        <div class="grid grid-cols-2 gap-2">
          <button
            type="button"
            class="min-h-10 rounded-xl border text-xs font-bold cursor-pointer"
            :class="mermaTipo === 'insumo' ? 'border-amber-500 bg-amber-950/70 text-amber-200' : 'border-stone-700 bg-stone-950 text-stone-400'"
            @click="mermaTipo = 'insumo'"
          >
            Insumo
          </button>
          <button
            type="button"
            class="min-h-10 rounded-xl border text-xs font-bold cursor-pointer"
            :class="mermaTipo === 'producto' ? 'border-amber-500 bg-amber-950/70 text-amber-200' : 'border-stone-700 bg-stone-950 text-stone-400'"
            @click="mermaTipo = 'producto'"
          >
            Producto simple
          </button>
        </div>

        <label class="block text-[11px] text-stone-400">
          Motivo
          <select v-model="mermaMotivoId" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100">
            <option v-for="m in fin.catalogos.merma_motivos" :key="m.id" :value="m.id">{{ m.nombre }}</option>
          </select>
        </label>

        <template v-if="mermaTipo === 'insumo'">
          <label class="block text-[11px] text-stone-400">
            Insumo
            <select v-model="mermaInsumoId" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100" @change="onSelectInsumoMerma">
              <option v-for="ins in inv.insumos" :key="ins.id" :value="ins.id">
                {{ ins.nombre }} (saldo: {{ ins.saldo_actual }} {{ ins.unidad_base?.codigo }})
              </option>
            </select>
          </label>
          <div class="grid grid-cols-2 gap-2">
            <label class="text-[11px] text-stone-400">
              Cantidad
              <input v-model="mermaCantidad" type="number" step="0.0001" min="0.0001" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100" />
            </label>
            <label class="text-[11px] text-stone-400">
              Unidad
              <select v-model="mermaUnidadId" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100">
                <option v-for="u in unidadesMerma" :key="u.id" :value="u.id">{{ u.codigo }} ({{ u.nombre }})</option>
              </select>
            </label>
          </div>
        </template>

        <template v-else>
          <label class="block text-[11px] text-stone-400">
            Producto simple (descuenta su receta del inventario)
            <select v-model="mermaProductoId" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100">
              <option v-for="p in productosSimples" :key="p.id" :value="p.id">{{ p.nombre }}</option>
            </select>
          </label>
          <label class="block text-[11px] text-stone-400">
            Piezas perdidas
            <input v-model="mermaCantidad" type="number" step="1" min="1" required class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100" />
          </label>
        </template>

        <input v-model="mermaNotas" type="text" placeholder="Notas (opcional)" class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100" />

        <button type="submit" :disabled="fin.loading" class="min-h-10 w-full rounded-xl bg-red-800 text-xs font-bold text-red-100 hover:bg-red-700 cursor-pointer disabled:opacity-50">
          Registrar Merma
        </button>
      </form>

      <div
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3"
        :class="puedeGestionar ? 'lg:col-span-2' : 'lg:col-span-3'"
      >
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-bold text-stone-100">Historial de Mermas</h3>
          <span class="text-xs font-bold tabular-nums text-red-300">Total: ${{ fin.totalMermasMxn }} MXN</span>
        </div>

        <div v-if="fin.mermas.length === 0" class="rounded-xl border border-dashed border-stone-800 p-6 text-center text-xs text-stone-500">
          Aún no hay mermas registradas.
        </div>

        <ul v-else class="max-h-[30rem] space-y-2 overflow-y-auto pr-1 text-xs">
          <li v-for="m in fin.mermas" :key="m.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-stone-800 bg-stone-950/80 p-3">
            <div>
              <p class="font-bold text-stone-100">
                <template v-if="m.insumo">{{ m.insumo.nombre }} · {{ m.insumo.cantidad }} {{ m.insumo.unidad_codigo }}</template>
                <template v-else-if="m.producto">{{ m.producto.cantidad }}× {{ m.producto.nombre }}</template>
              </p>
              <p class="text-[11px] text-stone-400">
                {{ m.motivo?.nombre }} · {{ new Date(m.creado_en).toLocaleString('es-MX') }}
                {{ m.notas ? `· ${m.notas}` : '' }}
              </p>
            </div>
            <span class="font-extrabold tabular-nums text-red-300">${{ m.costo_total_mxn }}</span>
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
