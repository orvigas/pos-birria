<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { X } from 'lucide-vue-next'
import { useAuthStore } from '../stores/auth'
import { useInventarioStore, type InsumoItem } from '../stores/inventario'

const auth = useAuthStore()
const inv = useInventarioStore()

const aviso = ref<string | null>(null)
const busqueda = ref('')
const filtroCategoriaId = ref<number | null>(null)
const soloStockBajo = ref(false)

// Formulario alta/edición insumo
const formId = ref<number | undefined>(undefined)
const formNombre = ref('')
const formCategoriaId = ref<number | null>(null)
const formUnidadBaseId = ref<number | null>(null)
const formCosto = ref('0.0000')
const formStockMinimo = ref('0.0000')
const formMerma = ref('0.00')

// Modal movimiento (compra / ajuste)
const insumoMov = ref<InsumoItem | null>(null)
const movTipo = ref<'entrada_compra' | 'ajuste'>('entrada_compra')
const movCantidad = ref('')
const movUnidadId = ref<number | null>(null)
const movCosto = ref('')
const movNotas = ref('')

// Modal kardex
const insumoKardex = ref<InsumoItem | null>(null)

const puedeGestionar = computed(() => auth.hasPermission('inventario.gestionar'))
const totalStockBajo = computed(() => inv.insumos.filter((i) => i.stock_bajo).length)
const unidadesParaMovimiento = computed(() =>
  insumoMov.value ? inv.unidadesCompatiblesPara(insumoMov.value.unidad_base_id) : [],
)

onMounted(async () => {
  await inv.cargarCatalogos()
  if (inv.catalogos.categorias.length > 0 && formCategoriaId.value === null) {
    formCategoriaId.value = inv.catalogos.categorias[0]?.id ?? null
  }
  if (inv.catalogos.unidades.length > 0 && formUnidadBaseId.value === null) {
    formUnidadBaseId.value = inv.catalogos.unidades[0]?.id ?? null
  }
  await recargar()
})

async function recargar(): Promise<void> {
  await inv.cargarInsumos({
    q: busqueda.value,
    categoria_id: filtroCategoriaId.value,
    solo_stock_bajo: soloStockBajo.value,
  })
}

function editarInsumo(item: InsumoItem): void {
  formId.value = item.id
  formNombre.value = item.nombre
  formCategoriaId.value = item.categoria_id
  formUnidadBaseId.value = item.unidad_base_id
  formCosto.value = item.costo_unitario_promedio_mxn
  formStockMinimo.value = item.stock_minimo
  formMerma.value = item.porcentaje_merma_estandar
}

function limpiarForm(): void {
  formId.value = undefined
  formNombre.value = ''
  formCosto.value = '0.0000'
  formStockMinimo.value = '0.0000'
  formMerma.value = '0.00'
}

async function submitInsumo(): Promise<void> {
  if (!formNombre.value.trim() || !formCategoriaId.value || !formUnidadBaseId.value) return
  aviso.value = null
  try {
    await inv.guardarInsumo({
      id: formId.value,
      categoria_id: formCategoriaId.value,
      unidad_base_id: formUnidadBaseId.value,
      nombre: formNombre.value.trim(),
      costo_unitario_promedio_mxn: formCosto.value || '0',
      stock_minimo: formStockMinimo.value || '0',
      porcentaje_merma_estandar: formMerma.value || '0',
    })
    aviso.value = formId.value ? 'Insumo actualizado.' : 'Insumo registrado.'
    limpiarForm()
  } catch {
    // Error visible en inv.error
  }
}

async function borrarInsumo(item: InsumoItem): Promise<void> {
  if (!window.confirm(`¿Eliminar el insumo "${item.nombre}"?`)) return
  aviso.value = null
  try {
    await inv.eliminarInsumo(item.id)
    aviso.value = `Insumo "${item.nombre}" eliminado.`
  } catch {
    // Error en inv.error
  }
}

function abrirMovimiento(item: InsumoItem): void {
  insumoMov.value = item
  movTipo.value = 'entrada_compra'
  movCantidad.value = ''
  movUnidadId.value = item.unidad_base_id
  movCosto.value = item.costo_unitario_promedio_mxn
  movNotas.value = ''
}

async function submitMovimiento(): Promise<void> {
  if (!insumoMov.value || !movCantidad.value) return
  aviso.value = null
  try {
    const actualizado = await inv.registrarMovimiento(insumoMov.value.id, {
      tipo: movTipo.value,
      cantidad: movCantidad.value,
      ...(movTipo.value === 'entrada_compra'
        ? {
            unidad_id: movUnidadId.value,
            costo_unitario_mxn: movCosto.value || '0',
          }
        : {}),
      notas: movNotas.value.trim() || undefined,
    })
    aviso.value = `Saldo actualizado para ${actualizado.nombre}: ${actualizado.saldo_actual} ${actualizado.unidad_base?.codigo ?? ''}.`
    insumoMov.value = null
  } catch {
    // Error en inv.error
  }
}

async function abrirKardex(item: InsumoItem): Promise<void> {
  insumoKardex.value = item
  await inv.cargarKardex(item.id)
}

function etiquetaTipoMovimiento(tipo: string): string {
  switch (tipo) {
    case 'entrada_compra':
      return 'Compra'
    case 'salida_venta_pos':
      return 'Venta POS'
    case 'reverso_cancelacion_pos':
      return 'Reverso POS'
    case 'salida_merma':
      return 'Merma'
    default:
      return 'Ajuste'
  }
}
</script>

<template>
  <div class="space-y-4">
    <p v-if="aviso" class="rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">
      {{ aviso }}
    </p>
    <p v-if="inv.error" class="rounded-xl border border-red-800/70 bg-red-950/60 px-4 py-2.5 text-xs text-red-200">
      {{ inv.error }}
    </p>

    <div class="grid gap-4 lg:grid-cols-3">
      <!-- Formulario Insumo -->
      <form
        v-if="puedeGestionar"
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3"
        @submit.prevent="submitInsumo"
      >
        <h3 class="text-sm font-bold text-birria-dorado">
          {{ formId ? 'Editar Insumo' : 'Nuevo Insumo' }}
        </h3>

        <input
          v-model="formNombre"
          type="text"
          required
          placeholder="Nombre (ej. Chambarete de Res)"
          class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
        />

        <div class="grid grid-cols-2 gap-2">
          <label class="text-[11px] text-stone-400">
            Categoría
            <select
              v-model="formCategoriaId"
              required
              class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            >
              <option v-for="c in inv.catalogos.categorias" :key="c.id" :value="c.id">{{ c.nombre }}</option>
            </select>
          </label>
          <label class="text-[11px] text-stone-400">
            Unidad base
            <select
              v-model="formUnidadBaseId"
              required
              class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            >
              <option v-for="u in inv.catalogos.unidades" :key="u.id" :value="u.id">
                {{ u.codigo }} ({{ u.nombre }})
              </option>
            </select>
          </label>
        </div>

        <div class="grid grid-cols-3 gap-2">
          <label class="text-[11px] text-stone-400">
            Costo unit. MXN
            <input
              v-model="formCosto"
              type="number"
              step="0.0001"
              min="0"
              class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            />
          </label>
          <label class="text-[11px] text-stone-400">
            Stock mínimo
            <input
              v-model="formStockMinimo"
              type="number"
              step="0.01"
              min="0"
              class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            />
          </label>
          <label class="text-[11px] text-stone-400">
            Merma %
            <input
              v-model="formMerma"
              type="number"
              step="0.01"
              min="0"
              max="99.99"
              class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            />
          </label>
        </div>

        <div class="flex gap-2 pt-1">
          <button
            type="submit"
            :disabled="inv.loading"
            class="min-h-10 flex-1 rounded-xl bg-birria-guinda text-xs font-bold text-amber-100 cursor-pointer disabled:opacity-50"
          >
            {{ formId ? 'Actualizar' : 'Crear Insumo' }}
          </button>
          <button
            v-if="formId"
            type="button"
            class="min-h-10 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer"
            @click="limpiarForm"
          >
            Cancelar
          </button>
        </div>
      </form>

      <!-- Listado de Insumos + Saldos -->
      <div
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3"
        :class="puedeGestionar ? 'lg:col-span-2' : 'lg:col-span-3'"
      >
        <div class="flex flex-wrap items-center gap-2">
          <input
            v-model="busqueda"
            type="search"
            placeholder="Buscar insumo..."
            class="min-h-10 min-w-40 flex-1 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
            @keyup.enter="recargar"
          />
          <select
            v-model="filtroCategoriaId"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            @change="recargar"
          >
            <option :value="null">Todas las categorías</option>
            <option v-for="c in inv.catalogos.categorias" :key="c.id" :value="c.id">{{ c.nombre }}</option>
          </select>
          <label class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-200 cursor-pointer">
            <input v-model="soloStockBajo" type="checkbox" @change="recargar" />
            Stock bajo ({{ totalStockBajo }})
          </label>
          <button
            type="button"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-stone-100 cursor-pointer"
            @click="recargar"
          >
            Buscar
          </button>
        </div>

        <div v-if="inv.insumos.length === 0" class="rounded-xl border border-dashed border-stone-800 p-6 text-center text-xs text-stone-500">
          No hay insumos registrados con estos filtros.
        </div>

        <ul v-else class="max-h-[34rem] space-y-2 overflow-y-auto pr-1">
          <li
            v-for="item in inv.insumos"
            :key="item.id"
            class="flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-stone-950/80 p-3 text-xs"
            :class="item.stock_bajo ? 'border-amber-600/70' : 'border-stone-800'"
          >
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-bold text-stone-100">{{ item.nombre }}</span>
                <span class="rounded bg-stone-800 px-1.5 py-0.5 text-[10px] text-stone-300">
                  {{ item.categoria?.nombre }}
                </span>
                <span
                  v-if="item.stock_bajo"
                  class="rounded-full border border-red-600/60 bg-red-950/80 px-2 py-0.5 text-[10px] font-bold text-red-200"
                >
                  Stock bajo
                </span>
              </div>
              <p class="mt-1 text-[11px] text-stone-400 tabular-nums">
                Saldo: <strong class="text-birria-dorado">{{ item.saldo_actual }} {{ item.unidad_base?.codigo }}</strong>
                · Mín: {{ item.stock_minimo }}
                · Costo prom: ${{ item.costo_unitario_promedio_mxn }}/{{ item.unidad_base?.codigo }}
              </p>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
              <button
                v-if="puedeGestionar"
                type="button"
                class="min-h-8 rounded-lg bg-emerald-700 px-2.5 text-[11px] font-bold text-white hover:bg-emerald-600 cursor-pointer"
                @click="abrirMovimiento(item)"
              >
                + Compra / Ajuste
              </button>
              <button
                type="button"
                class="min-h-8 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-[11px] text-stone-200 hover:bg-stone-800 cursor-pointer"
                @click="abrirKardex(item)"
              >
                Kardex
              </button>
              <button
                v-if="puedeGestionar"
                type="button"
                class="min-h-8 rounded-lg border border-stone-700 px-2.5 text-[11px] text-stone-200 cursor-pointer"
                @click="editarInsumo(item)"
              >
                Editar
              </button>
              <button
                v-if="puedeGestionar"
                type="button"
                class="min-h-8 rounded-lg border border-red-800/60 px-2.5 text-[11px] text-red-300 cursor-pointer"
                @click="borrarInsumo(item)"
              >
                Eliminar
              </button>
            </div>
          </li>
        </ul>
      </div>
    </div>

    <!-- Modal Compra / Ajuste -->
    <div v-if="insumoMov" class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4">
      <form
        class="w-full max-w-md rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-3"
        @submit.prevent="submitMovimiento"
      >
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-bold text-birria-dorado">
            Movimiento · {{ insumoMov.nombre }}
          </h3>
          <button type="button" aria-label="Cerrar" class="inline-flex items-center text-xs text-stone-400 hover:text-stone-200 cursor-pointer" @click="insumoMov = null">
            <X class="h-4 w-4 shrink-0" />
          </button>
        </div>

        <p class="text-xs text-stone-400">
          Saldo actual: <strong class="text-stone-100">{{ insumoMov.saldo_actual }} {{ insumoMov.unidad_base?.codigo }}</strong>
        </p>

        <div class="grid grid-cols-2 gap-2">
          <button
            type="button"
            class="min-h-10 rounded-xl border text-xs font-bold cursor-pointer"
            :class="movTipo === 'entrada_compra' ? 'border-emerald-500 bg-emerald-950/70 text-emerald-200' : 'border-stone-700 bg-stone-950 text-stone-400'"
            @click="movTipo = 'entrada_compra'"
          >
            Entrada por Compra
          </button>
          <button
            type="button"
            class="min-h-10 rounded-xl border text-xs font-bold cursor-pointer"
            :class="movTipo === 'ajuste' ? 'border-amber-500 bg-amber-950/70 text-amber-200' : 'border-stone-700 bg-stone-950 text-stone-400'"
            @click="movTipo = 'ajuste'"
          >
            Ajuste Manual (+/-)
          </button>
        </div>

        <div class="grid grid-cols-2 gap-2">
          <label class="text-xs text-stone-300">
            Cantidad {{ movTipo === 'ajuste' ? '(+ o -)' : '' }}
            <input
              v-model="movCantidad"
              type="number"
              step="0.0001"
              required
              placeholder="Ej. 2"
              class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
            />
          </label>
          <label v-if="movTipo === 'entrada_compra'" class="text-xs text-stone-300">
            Unidad capturada
            <select
              v-model="movUnidadId"
              class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            >
              <option v-for="u in unidadesParaMovimiento" :key="u.id" :value="u.id">
                {{ u.codigo }} ({{ u.nombre }})
              </option>
            </select>
          </label>
        </div>

        <label v-if="movTipo === 'entrada_compra'" class="block text-xs text-stone-300">
          Costo unitario MXN (por unidad seleccionada)
          <input
            v-model="movCosto"
            type="number"
            step="0.0001"
            min="0"
            required
            class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          />
          <span class="mt-0.5 block text-[11px] text-stone-400">
            Recalcula automáticamente el costo promedio ponderado en unidad base ({{ insumoMov.unidad_base?.codigo }}).
          </span>
        </label>

        <label class="block text-xs text-stone-300">
          Notas {{ movTipo === 'ajuste' ? '(obligatorio)' : '(opcional)' }}
          <input
            v-model="movNotas"
            type="text"
            :required="movTipo === 'ajuste'"
            placeholder="Ej. Compra carnicería / Conteo físico cierre"
            class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          />
        </label>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="min-h-10 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer" @click="insumoMov = null">
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="inv.loading"
            class="min-h-10 rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white cursor-pointer disabled:opacity-50"
          >
            Guardar movimiento
          </button>
        </div>
      </form>
    </div>

    <!-- Modal Kardex -->
    <div v-if="insumoKardex" class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4">
      <div class="max-h-[85vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-3">
        <div class="flex items-center justify-between">
          <div>
            <h3 class="text-sm font-bold text-birria-dorado">Kardex · {{ insumoKardex.nombre }}</h3>
            <p class="text-xs text-stone-400">
              Saldo actual: {{ insumoKardex.saldo_actual }} {{ insumoKardex.unidad_base?.codigo }}
            </p>
          </div>
          <button type="button" class="inline-flex items-center gap-1 text-xs text-stone-400 hover:text-stone-200 cursor-pointer" @click="insumoKardex = null">
            <X class="h-3.5 w-3.5 shrink-0" />
            <span>Cerrar</span>
          </button>
        </div>

        <div v-if="inv.kardex.length === 0" class="rounded-xl border border-dashed border-stone-800 p-6 text-center text-xs text-stone-500">
          Sin movimientos registrados aún.
        </div>

        <ul v-else class="space-y-1.5 text-xs">
          <li
            v-for="m in inv.kardex"
            :key="m.id"
            class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-stone-800 bg-stone-950/80 px-3 py-2"
          >
            <div>
              <span class="font-bold text-stone-200">{{ etiquetaTipoMovimiento(m.tipo) }}</span>
              <span v-if="m.notas" class="ml-2 text-stone-400">· {{ m.notas }}</span>
              <p class="text-[11px] text-stone-500">
                {{ m.creado_en ? new Date(m.creado_en).toLocaleString('es-MX') : '' }}
                {{ m.usuario ? `· ${m.usuario.nombre}` : '' }}
              </p>
            </div>
            <div class="text-right tabular-nums">
              <span
                class="font-extrabold"
                :class="Number(m.cantidad) >= 0 ? 'text-emerald-300' : 'text-red-300'"
              >
                {{ Number(m.cantidad) >= 0 ? '+' : '' }}{{ m.cantidad }} {{ insumoKardex.unidad_base?.codigo }}
              </span>
              <p class="text-[11px] text-stone-400">${{ m.costo_unitario_mxn }}</p>
            </div>
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
