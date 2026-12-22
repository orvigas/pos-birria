<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  ChefHat,
  Package,
  Plus,
  Save,
  SlidersHorizontal,
  Trash2,
} from '@lucide/vue'
import { useAdminStore } from '../stores/admin'
import { useCatalogoStore } from '../stores/catalogo'
import { useInventarioStore, type RecetaProductoPayload } from '../stores/inventario'
import { useOrdenesStore } from '../stores/ordenes'

const admin = useAdminStore()
const catalogo = useCatalogoStore()
const inv = useInventarioStore()
const ordenes = useOrdenesStore()

const modo = ref<'recetas' | 'empaques' | 'modificadores'>('recetas')
const aviso = ref<string | null>(null)
const errorLocal = ref<string | null>(null)
const guardando = ref(false)

// Receta producto simple
const prodSeleccionadoId = ref<number | null>(null)
const recetaData = ref<RecetaProductoPayload | null>(null)
const rendimientoPorciones = ref('1.0000')
const recetaNotas = ref('')
const recetaFilas = ref<Array<{ insumo_id: number; cantidad_base: string }>>([])

// Empaques por canal
const empProdId = ref<number | null>(null)
const empFilas = ref<Array<{ canal_venta_id: number; insumo_id: number; cantidad_base: string }>>([])

// Modificadores
const modSeleccionadoId = ref<number | null>(null)
const modFilas = ref<Array<{ insumo_id: number; cantidad_base: string }>>([])

const productosSimples = computed(() => admin.productos.filter((p) => p.tipo === 'simple'))
const productosEmpaque = computed(() => admin.productos.filter((p) => p.tipo === 'simple' || p.tipo === 'combo'))
const modificadores = computed(() => catalogo.snapshot?.modificadores ?? [])
const canales = computed(() => ordenes.catalogos.canales_venta)

const costoEstimadoEnVivo = computed(() => {
  let total = 0
  for (const fila of recetaFilas.value) {
    const insumo = inv.insumos.find((i) => i.id === fila.insumo_id)
    if (!insumo) continue
    total += Number(fila.cantidad_base || 0) * Number(insumo.costo_unitario_promedio_mxn || 0)
  }
  const rend = Math.max(0.0001, Number(rendimientoPorciones.value || 1))
  return (total / rend).toFixed(2)
})

onMounted(async () => {
  await Promise.all([
    inv.cargarCatalogos(),
    inv.cargarInsumos({ per_page: 100 }),
    admin.cargarProductos(),
    catalogo.hidratarDesdeDexie(),
    ordenes.hidratarCatalogosPos(),
  ])
  if (ordenes.catalogos.canales_venta.length === 0) {
    await ordenes.sincronizarCatalogosPos()
  }
  if (productosSimples.value.length > 0 && prodSeleccionadoId.value === null) {
    prodSeleccionadoId.value = productosSimples.value[0]?.id ?? null
    if (prodSeleccionadoId.value) await cargarReceta(prodSeleccionadoId.value)
  }
  if (productosEmpaque.value.length > 0 && empProdId.value === null) {
    empProdId.value = productosEmpaque.value[0]?.id ?? null
  }
  if (modificadores.value.length > 0 && modSeleccionadoId.value === null) {
    modSeleccionadoId.value = modificadores.value[0]?.id ?? null
  }
})

async function cargarReceta(productoId: number): Promise<void> {
  errorLocal.value = null
  aviso.value = null
  try {
    const data = await inv.obtenerRecetaProducto(productoId)
    recetaData.value = data
    rendimientoPorciones.value = data.receta?.rendimiento_porciones ?? '1.0000'
    recetaNotas.value = data.receta?.notas ?? ''
    recetaFilas.value = data.items.map((it) => ({
      insumo_id: it.insumo_id,
      cantidad_base: it.cantidad_base,
    }))
  } catch (err) {
    errorLocal.value = err instanceof Error ? err.message : 'No se pudo cargar la receta.'
  }
}

function agregarFilaReceta(): void {
  const primero = inv.insumos[0]
  if (!primero) return
  recetaFilas.value.push({ insumo_id: primero.id, cantidad_base: '1.0000' })
}

async function guardarReceta(): Promise<void> {
  if (!prodSeleccionadoId.value || recetaFilas.value.length === 0) return
  guardando.value = true
  errorLocal.value = null
  aviso.value = null
  try {
    recetaData.value = await inv.guardarRecetaProducto(prodSeleccionadoId.value, {
      rendimiento_porciones: rendimientoPorciones.value || '1',
      notas: recetaNotas.value.trim() || null,
      items: recetaFilas.value,
    })
    aviso.value = 'Receta guardada y costeo actualizado.'
  } catch (err) {
    errorLocal.value = err instanceof Error ? err.message : 'Error al guardar receta.'
  } finally {
    guardando.value = false
  }
}

async function cargarEmpaques(): Promise<void> {
  if (!empProdId.value) return
  errorLocal.value = null
  aviso.value = null
  try {
    const rows = await inv.obtenerEmpaquesProducto(empProdId.value)
    empFilas.value = rows.map((r) => ({
      canal_venta_id: r.canal_venta_id,
      insumo_id: r.insumo_id,
      cantidad_base: r.cantidad_base,
    }))
  } catch (err) {
    errorLocal.value = err instanceof Error ? err.message : 'No se pudieron cargar los empaques.'
  }
}

function agregarFilaEmpaque(): void {
  const canal = canales.value[0]
  const insumo = inv.insumos[0]
  if (!canal || !insumo) return
  empFilas.value.push({ canal_venta_id: canal.id, insumo_id: insumo.id, cantidad_base: '1.0000' })
}

async function guardarEmpaques(): Promise<void> {
  if (!empProdId.value) return
  guardando.value = true
  errorLocal.value = null
  aviso.value = null
  try {
    await inv.guardarEmpaquesProducto(empProdId.value, empFilas.value)
    aviso.value = 'Empaques por canal actualizados.'
  } catch (err) {
    errorLocal.value = err instanceof Error ? err.message : 'Error al guardar empaques.'
  } finally {
    guardando.value = false
  }
}

async function cargarModificador(): Promise<void> {
  if (!modSeleccionadoId.value) return
  errorLocal.value = null
  aviso.value = null
  try {
    const rows = await inv.obtenerModificadorInsumos(modSeleccionadoId.value)
    modFilas.value = rows.map((r) => ({
      insumo_id: r.insumo_id,
      cantidad_base: r.cantidad_base,
    }))
  } catch (err) {
    errorLocal.value = err instanceof Error ? err.message : 'No se pudieron cargar los insumos del modificador.'
  }
}

function agregarFilaModificador(): void {
  const insumo = inv.insumos[0]
  if (!insumo) return
  modFilas.value.push({ insumo_id: insumo.id, cantidad_base: '1.0000' })
}

async function guardarModificador(): Promise<void> {
  if (!modSeleccionadoId.value) return
  guardando.value = true
  errorLocal.value = null
  aviso.value = null
  try {
    await inv.guardarModificadorInsumos(modSeleccionadoId.value, modFilas.value)
    aviso.value = 'Insumos del modificador actualizados.'
  } catch (err) {
    errorLocal.value = err instanceof Error ? err.message : 'Error al guardar modificador.'
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap gap-2">
      <button
        type="button"
        class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
        :class="modo === 'recetas' ? 'border-birria-dorado bg-birria-dorado/20 text-birria-dorado' : 'border-stone-700 bg-stone-900 text-stone-300'"
        @click="modo = 'recetas'"
      >
        <ChefHat class="h-4 w-4 shrink-0" />
        <span>Recetas por Producto Simple</span>
      </button>
      <button
        type="button"
        class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
        :class="modo === 'empaques' ? 'border-birria-dorado bg-birria-dorado/20 text-birria-dorado' : 'border-stone-700 bg-stone-900 text-stone-300'"
        @click="modo = 'empaques'; cargarEmpaques()"
      >
        <Package class="h-4 w-4 shrink-0" />
        <span>Empaques por Canal</span>
      </button>
      <button
        type="button"
        class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
        :class="modo === 'modificadores' ? 'border-birria-dorado bg-birria-dorado/20 text-birria-dorado' : 'border-stone-700 bg-stone-900 text-stone-300'"
        @click="modo = 'modificadores'; cargarModificador()"
      >
        <SlidersHorizontal class="h-4 w-4 shrink-0" />
        <span>Insumos de Modificadores</span>
      </button>
    </div>

    <p v-if="aviso" class="rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">
      {{ aviso }}
    </p>
    <p v-if="errorLocal" class="rounded-xl border border-red-800/70 bg-red-950/60 px-4 py-2.5 text-xs text-red-200">
      {{ errorLocal }}
    </p>

    <!-- 1. Recetas por Producto Simple -->
    <div v-if="modo === 'recetas'" class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-4">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <label class="min-w-60 flex-1 text-xs text-stone-300">
          Producto simple (los combos descuentan automáticamente sus componentes)
          <select
            v-model="prodSeleccionadoId"
            class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
            @change="prodSeleccionadoId && cargarReceta(prodSeleccionadoId)"
          >
            <option v-for="p in productosSimples" :key="p.id" :value="p.id">
              {{ p.nombre }} (${{ p.precio_base_mxn }})
            </option>
          </select>
        </label>

        <div v-if="recetaData" class="flex flex-wrap gap-3 rounded-xl border border-stone-800 bg-stone-950 px-3.5 py-2 text-xs tabular-nums">
          <div>
            <span class="block text-[10px] uppercase text-stone-400">Costo / porción</span>
            <strong class="text-amber-300">${{ costoEstimadoEnVivo }} MXN</strong>
          </div>
          <div>
            <span class="block text-[10px] uppercase text-stone-400">Precio venta</span>
            <strong class="text-stone-100">${{ recetaData.producto.precio_base_mxn }} MXN</strong>
          </div>
          <div>
            <span class="block text-[10px] uppercase text-stone-400">Margen guardado</span>
            <strong class="text-emerald-300">
              ${{ recetaData.costeo.margen_estimado_mxn }} ({{ recetaData.costeo.margen_porcentaje }}%)
            </strong>
          </div>
        </div>
      </div>

      <div class="grid gap-2 sm:grid-cols-3">
        <label class="text-xs text-stone-300">
          Rendimiento (porciones)
          <input
            v-model="rendimientoPorciones"
            type="number"
            step="0.01"
            min="0.01"
            class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          />
        </label>
        <label class="text-xs text-stone-300 sm:col-span-2">
          Notas de preparación (opcional)
          <input
            v-model="recetaNotas"
            type="text"
            placeholder="Ej. Pesar carne cocida sin caldo"
            class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          />
        </label>
      </div>

      <div class="space-y-2">
        <div class="flex items-center justify-between">
          <h4 class="text-xs font-bold uppercase text-stone-300">Ingredientes / Insumos</h4>
          <button
            type="button"
            :disabled="inv.insumos.length === 0"
            class="inline-flex min-h-8 items-center gap-1 rounded-lg border border-birria-ambar/60 bg-birria-guinda px-3 text-[11px] font-bold text-amber-100 cursor-pointer disabled:opacity-40"
            @click="agregarFilaReceta"
          >
            <Plus class="h-3.5 w-3.5 shrink-0" />
            <span>Agregar insumo</span>
          </button>
        </div>

        <div v-if="recetaFilas.length === 0" class="flex flex-col items-center gap-1.5 rounded-xl border border-dashed border-stone-800 p-4 text-center text-xs text-stone-500">
          <ChefHat class="h-5 w-5 text-stone-600" />
          <p>Este producto aún no tiene ingredientes configurados.</p>
        </div>

        <div
          v-for="(fila, idx) in recetaFilas"
          :key="idx"
          class="flex flex-wrap items-center gap-2 rounded-xl border border-stone-800 bg-stone-950/80 p-2.5"
        >
          <select
            v-model="fila.insumo_id"
            class="min-h-9 min-w-48 flex-1 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100"
          >
            <option v-for="ins in inv.insumos" :key="ins.id" :value="ins.id">
              {{ ins.nombre }} ({{ ins.unidad_base?.codigo }})
            </option>
          </select>
          <input
            v-model="fila.cantidad_base"
            type="number"
            step="0.0001"
            min="0.0001"
            class="min-h-9 w-28 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100 tabular-nums"
          />
          <button
            type="button"
            class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-red-800/60 px-2.5 text-xs text-red-300 cursor-pointer"
            @click="recetaFilas.splice(idx, 1)"
          >
            <Trash2 class="h-3.5 w-3.5 shrink-0" />
            <span>Quitar</span>
          </button>
        </div>
      </div>

      <div class="flex justify-end">
        <button
          type="button"
          :disabled="guardando || recetaFilas.length === 0"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-emerald-600 px-5 text-xs font-bold text-white cursor-pointer disabled:opacity-40"
          @click="guardarReceta"
        >
          <Save class="h-4 w-4 shrink-0" />
          <span>Guardar Receta</span>
        </button>
      </div>
    </div>

    <!-- 2. Empaques por Canal -->
    <div v-if="modo === 'empaques'" class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-4">
      <div class="flex flex-wrap items-end justify-between gap-2">
        <label class="min-w-60 flex-1 text-xs text-stone-300">
          Producto o Combo (el empaque de un combo tiene precedencia sobre sus componentes)
          <select
            v-model="empProdId"
            class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
            @change="cargarEmpaques"
          >
            <option v-for="p in productosEmpaque" :key="p.id" :value="p.id">
              {{ p.nombre }} [{{ p.tipo }}]
            </option>
          </select>
        </label>
        <button
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-birria-ambar/60 bg-birria-guinda px-3 text-xs font-bold text-amber-100 cursor-pointer"
          @click="agregarFilaEmpaque"
        >
          <Plus class="h-4 w-4 shrink-0" />
          <span>Agregar empaque</span>
        </button>
      </div>

      <div v-if="empFilas.length === 0" class="flex flex-col items-center gap-1.5 rounded-xl border border-dashed border-stone-800 p-4 text-center text-xs text-stone-500">
        <Package class="h-5 w-5 text-stone-600" />
        <p>Sin empaques asignados por canal.</p>
      </div>

      <div
        v-for="(fila, idx) in empFilas"
        :key="idx"
        class="flex flex-wrap items-center gap-2 rounded-xl border border-stone-800 bg-stone-950/80 p-2.5"
      >
        <select
          v-model="fila.canal_venta_id"
          class="min-h-9 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100"
        >
          <option v-for="c in canales" :key="c.id" :value="c.id">{{ c.nombre }}</option>
        </select>
        <select
          v-model="fila.insumo_id"
          class="min-h-9 min-w-44 flex-1 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100"
        >
          <option v-for="ins in inv.insumos" :key="ins.id" :value="ins.id">
            {{ ins.nombre }} ({{ ins.unidad_base?.codigo }})
          </option>
        </select>
        <input
          v-model="fila.cantidad_base"
          type="number"
          step="0.0001"
          min="0.0001"
          class="min-h-9 w-24 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100"
        />
        <button
          type="button"
          class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-red-800/60 px-2.5 text-xs text-red-300 cursor-pointer"
          @click="empFilas.splice(idx, 1)"
        >
          <Trash2 class="h-3.5 w-3.5 shrink-0" />
          <span>Quitar</span>
        </button>
      </div>

      <div class="flex justify-end">
        <button
          type="button"
          :disabled="guardando"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-emerald-600 px-5 text-xs font-bold text-white cursor-pointer disabled:opacity-40"
          @click="guardarEmpaques"
        >
          <Save class="h-4 w-4 shrink-0" />
          <span>Guardar Empaques</span>
        </button>
      </div>
    </div>

    <!-- 3. Insumos de Modificadores -->
    <div v-if="modo === 'modificadores'" class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-4">
      <div class="flex flex-wrap items-end justify-between gap-2">
        <label class="min-w-60 flex-1 text-xs text-stone-300">
          Modificador (ej. Queso extra)
          <select
            v-model="modSeleccionadoId"
            class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
            @change="cargarModificador"
          >
            <option v-for="m in modificadores" :key="m.id" :value="m.id">
              {{ m.nombre }} (+${{ m.precio_extra_mxn }})
            </option>
          </select>
        </label>
        <button
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-birria-ambar/60 bg-birria-guinda px-3 text-xs font-bold text-amber-100 cursor-pointer"
          @click="agregarFilaModificador"
        >
          <Plus class="h-4 w-4 shrink-0" />
          <span>Agregar insumo</span>
        </button>
      </div>

      <div v-if="modFilas.length === 0" class="flex flex-col items-center gap-1.5 rounded-xl border border-dashed border-stone-800 p-4 text-center text-xs text-stone-500">
        <SlidersHorizontal class="h-5 w-5 text-stone-600" />
        <p>Sin insumos asociados a este modificador.</p>
      </div>

      <div
        v-for="(fila, idx) in modFilas"
        :key="idx"
        class="flex flex-wrap items-center gap-2 rounded-xl border border-stone-800 bg-stone-950/80 p-2.5"
      >
        <select
          v-model="fila.insumo_id"
          class="min-h-9 min-w-48 flex-1 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100"
        >
          <option v-for="ins in inv.insumos" :key="ins.id" :value="ins.id">
            {{ ins.nombre }} ({{ ins.unidad_base?.codigo }})
          </option>
        </select>
        <input
          v-model="fila.cantidad_base"
          type="number"
          step="0.0001"
          min="0.0001"
          class="min-h-9 w-28 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100"
        />
        <button
          type="button"
          class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-red-800/60 px-2.5 text-xs text-red-300 cursor-pointer"
          @click="modFilas.splice(idx, 1)"
        >
          <Trash2 class="h-3.5 w-3.5 shrink-0" />
          <span>Quitar</span>
        </button>
      </div>

      <div class="flex justify-end">
        <button
          type="button"
          :disabled="guardando"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-emerald-600 px-5 text-xs font-bold text-white cursor-pointer disabled:opacity-40"
          @click="guardarModificador"
        >
          <Save class="h-4 w-4 shrink-0" />
          <span>Guardar Modificador</span>
        </button>
      </div>
    </div>
  </div>
</template>
