<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { Copy, Gift, Megaphone, Pause, Play, RefreshCw, Ticket } from '@lucide/vue'
import {
  actualizarCampanaAdmin,
  emitirCuponManualAdmin,
  listarCampanasAdmin,
  listarCuponesAdmin,
  type CampanaAdmin,
  type CuponAdmin,
} from '../services/marketing'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()

const campanas = ref<CampanaAdmin[]>([])
const cupones = ref<CuponAdmin[]>([])
const loading = ref(false)
const guardandoId = ref<number | null>(null)
const emitiendoId = ref<number | null>(null)
const editando = ref<CampanaAdmin | null>(null)
const editMinSemana = ref('')
const editMinFin = ref('')
const editVigencia = ref('')
const aviso = ref<string | null>(null)
const error = ref<string | null>(null)
const ultimoCodigoEmitido = ref<string | null>(null)

async function cargar(): Promise<void> {
  if (!auth.token) return
  loading.value = true
  error.value = null
  try {
    const [listaCampanas, listaCupones] = await Promise.all([
      listarCampanasAdmin(auth.token),
      listarCuponesAdmin(auth.token),
    ])
    campanas.value = listaCampanas
    cupones.value = listaCupones
  } catch (err) {
    error.value = err instanceof Error ? err.message : 'No se pudieron cargar las campañas.'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void cargar()
})

function etiquetaTipo(tipo: CampanaAdmin['tipo']): string {
  switch (tipo) {
    case 'BIENVENIDA_CLUB':
      return 'Club Birriero'
    case 'REFERIDO_AMIGO':
      return 'Referido (Amigo)'
    case 'REFERIDO_PREMIO':
      return 'Referido (Premio)'
    default:
      return 'Dinámica Facebook'
  }
}

function claseEstadoCupon(estado: CuponAdmin['estado']): string {
  switch (estado) {
    case 'emitido':
      return 'border-emerald-700/60 bg-emerald-950/50 text-emerald-300'
    case 'reservado':
      return 'border-amber-700/60 bg-amber-950/50 text-amber-300'
    case 'canjeado':
      return 'border-sky-700/60 bg-sky-950/50 text-sky-300'
    default:
      return 'border-stone-700 bg-stone-900 text-stone-400'
  }
}

async function toggleActiva(c: CampanaAdmin): Promise<void> {
  if (!auth.token) return
  guardandoId.value = c.id
  error.value = null
  aviso.value = null
  try {
    const actualizada = await actualizarCampanaAdmin(auth.token, c.id, { activo: !c.activo })
    campanas.value = campanas.value.map((x) => (x.id === actualizada.id ? actualizada : x))
    aviso.value = actualizada.activo ? `Campaña "${actualizada.nombre}" activada.` : `Campaña "${actualizada.nombre}" pausada.`
  } catch (err) {
    error.value = err instanceof Error ? err.message : 'No se pudo actualizar la campaña.'
  } finally {
    guardandoId.value = null
  }
}

function abrirEdicion(c: CampanaAdmin): void {
  editando.value = c
  editMinSemana.value = c.consumo_minimo_entre_semana_mxn
  editMinFin.value = c.consumo_minimo_fin_semana_mxn
  editVigencia.value = String(c.vigencia_dias_cupon)
}

async function guardarEdicion(): Promise<void> {
  if (!auth.token || !editando.value) return
  guardandoId.value = editando.value.id
  error.value = null
  aviso.value = null
  try {
    const actualizada = await actualizarCampanaAdmin(auth.token, editando.value.id, {
      consumo_minimo_entre_semana_mxn: Number(editMinSemana.value),
      consumo_minimo_fin_semana_mxn: Number(editMinFin.value),
      vigencia_dias_cupon: Number(editVigencia.value),
    })
    campanas.value = campanas.value.map((x) => (x.id === actualizada.id ? actualizada : x))
    aviso.value = `Campaña "${actualizada.nombre}" actualizada.`
    editando.value = null
  } catch (err) {
    error.value = err instanceof Error ? err.message : 'No se pudieron guardar los cambios.'
  } finally {
    guardandoId.value = null
  }
}

async function emitirManual(c: CampanaAdmin): Promise<void> {
  if (!auth.token) return
  emitiendoId.value = c.id
  error.value = null
  aviso.value = null
  try {
    const cupon = await emitirCuponManualAdmin(auth.token, c.id, c.vigencia_dias_cupon)
    cupones.value = [cupon, ...cupones.value.slice(0, 29)]
    ultimoCodigoEmitido.value = cupon.codigo
    aviso.value = `Cupón emitido: ${cupon.codigo} (${cupon.producto_regalo_nombre}).`
    campanas.value = campanas.value.map((x) =>
      x.id === c.id ? { ...x, metricas: { ...x.metricas, emitidos: x.metricas.emitidos + 1 } } : x,
    )
  } catch (err) {
    error.value = err instanceof Error ? err.message : 'No se pudo emitir el cupón.'
  } finally {
    emitiendoId.value = null
  }
}

async function copiarCodigo(codigo: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(codigo)
    aviso.value = `Código ${codigo} copiado al portapapeles.`
  } catch {
    aviso.value = `Código listo para compartir: ${codigo}`
  }
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <div>
        <h3 class="inline-flex items-center gap-2 text-sm font-bold text-stone-100">
          <Megaphone class="h-4 w-4 text-birria-dorado shrink-0" />
          <span>Campañas Promocionales, Club Birriero y Referidos</span>
        </h3>
        <p class="mt-0.5 text-xs text-stone-400">
          Controla consumos mínimos, vigencia, pausa/activación y emisión manual de cupones para ganadores de dinámicas en Facebook.
        </p>
      </div>
      <button
        type="button"
        :disabled="loading"
        class="inline-flex min-h-9 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs font-semibold text-stone-200 cursor-pointer disabled:opacity-50"
        @click="cargar"
      >
        <RefreshCw class="h-3.5 w-3.5 shrink-0" :class="loading ? 'animate-spin' : ''" />
        <span>Actualizar</span>
      </button>
    </div>

    <div
      v-if="aviso"
      class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200"
    >
      <span>{{ aviso }}</span>
      <button
        v-if="ultimoCodigoEmitido"
        type="button"
        class="inline-flex items-center gap-1 rounded-lg border border-emerald-600/70 bg-emerald-900/60 px-2.5 py-1 text-[11px] font-bold text-emerald-100 cursor-pointer"
        @click="copiarCodigo(ultimoCodigoEmitido)"
      >
        <Copy class="h-3 w-3" />
        <span>Copiar {{ ultimoCodigoEmitido }}</span>
      </button>
    </div>

    <p v-if="error" class="rounded-xl border border-red-700/60 bg-red-950/50 px-4 py-2.5 text-xs text-red-200">
      {{ error }}
    </p>

    <div v-if="campanas.length === 0 && !loading" class="rounded-2xl border border-dashed border-stone-800 p-6 text-center text-xs text-stone-500">
      No hay campañas registradas todavía.
    </div>

    <div class="grid gap-3 md:grid-cols-2">
      <article
        v-for="c in campanas"
        :key="c.id"
        class="flex flex-col justify-between gap-3 rounded-2xl border bg-stone-900/90 p-4"
        :class="c.activo ? 'border-stone-800' : 'border-stone-800/60 opacity-80'"
      >
        <div class="space-y-2">
          <div class="flex items-start justify-between gap-2">
            <div>
              <span class="inline-block rounded-full border border-birria-ambar/40 bg-birria-guinda/40 px-2 py-0.5 text-[10px] font-bold text-amber-200">
                {{ etiquetaTipo(c.tipo) }}
              </span>
              <h4 class="mt-1 text-sm font-bold text-stone-100">{{ c.nombre }}</h4>
            </div>
            <span
              class="rounded-full px-2 py-0.5 text-[10px] font-bold"
              :class="c.activo ? 'bg-emerald-950 text-emerald-300 border border-emerald-700/50' : 'bg-stone-800 text-stone-400'"
            >
              {{ c.activo ? 'Activa' : 'Pausada' }}
            </span>
          </div>

          <p v-if="c.descripcion" class="text-xs text-stone-400">{{ c.descripcion }}</p>

          <div class="grid grid-cols-2 gap-2 rounded-xl border border-stone-800 bg-stone-950/70 p-2.5 text-[11px]">
            <div>
              <p class="text-stone-500">Regalo</p>
              <p class="font-semibold text-stone-200">{{ c.producto_regalo_nombre }} (${{ c.producto_regalo_precio_mxn }})</p>
            </div>
            <div>
              <p class="text-stone-500">Vigencia cupón</p>
              <p class="font-semibold text-stone-200">{{ c.vigencia_dias_cupon }} días</p>
            </div>
            <div>
              <p class="text-stone-500">Mín. lun–vie / sáb–dom</p>
              <p class="font-semibold text-birria-dorado">
                ${{ c.consumo_minimo_entre_semana_mxn }} / ${{ c.consumo_minimo_fin_semana_mxn }}
              </p>
            </div>
            <div>
              <p class="text-stone-500">Cupones</p>
              <p class="font-semibold text-stone-200">
                {{ c.metricas.emitidos }} em · {{ c.metricas.reservados }} res · {{ c.metricas.canjeados }} canj
              </p>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap gap-2">
          <button
            type="button"
            :disabled="emitiendoId === c.id"
            class="inline-flex min-h-9 flex-1 items-center justify-center gap-1.5 rounded-xl bg-birria-guinda px-3 text-xs font-bold text-amber-100 cursor-pointer disabled:opacity-50"
            @click="emitirManual(c)"
          >
            <Gift class="h-3.5 w-3.5 shrink-0" />
            <span>{{ emitiendoId === c.id ? 'Emitiendo...' : 'Emitir cupón manual' }}</span>
          </button>
          <button
            type="button"
            class="inline-flex min-h-9 items-center justify-center rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs font-semibold text-stone-200 cursor-pointer"
            @click="abrirEdicion(c)"
          >
            Editar
          </button>
          <button
            type="button"
            :disabled="guardandoId === c.id"
            class="inline-flex min-h-9 items-center justify-center gap-1 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs font-semibold text-stone-200 cursor-pointer disabled:opacity-50"
            @click="toggleActiva(c)"
          >
            <Pause v-if="c.activo" class="h-3.5 w-3.5" />
            <Play v-else class="h-3.5 w-3.5" />
            <span>{{ c.activo ? 'Pausar' : 'Activar' }}</span>
          </button>
        </div>
      </article>
    </div>

    <!-- Modal edición compacta -->
    <div v-if="editando" class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4">
      <div class="w-full max-w-sm space-y-3 rounded-2xl border border-stone-700 bg-stone-900 p-5">
        <h4 class="text-sm font-bold text-stone-100">Editar: {{ editando.nombre }}</h4>
        <label class="block text-xs text-stone-300">
          Consumo mínimo lun–vie (MXN)
          <input v-model="editMinSemana" type="number" step="0.01" min="0" class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        </label>
        <label class="block text-xs text-stone-300">
          Consumo mínimo sáb–dom (MXN)
          <input v-model="editMinFin" type="number" step="0.01" min="0" class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        </label>
        <label class="block text-xs text-stone-300">
          Vigencia del cupón (días)
          <input v-model="editVigencia" type="number" step="1" min="1" max="365" class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        </label>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="min-h-9 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer" @click="editando = null">
            Cancelar
          </button>
          <button
            type="button"
            :disabled="guardandoId !== null"
            class="min-h-9 rounded-xl bg-birria-guinda px-4 text-xs font-bold text-amber-100 cursor-pointer disabled:opacity-50"
            @click="guardarEdicion"
          >
            Guardar
          </button>
        </div>
      </div>
    </div>

    <!-- Últimos cupones -->
    <div class="space-y-2 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <h4 class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-stone-300">
        <Ticket class="h-3.5 w-3.5 text-birria-dorado" />
        <span>Últimos cupones emitidos</span>
      </h4>
      <div v-if="cupones.length === 0" class="py-4 text-center text-xs text-stone-500">
        Aún no se han emitido cupones.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead>
            <tr class="border-b border-stone-800 text-[11px] text-stone-400">
              <th class="py-2 pr-3">Código</th>
              <th class="py-2 pr-3">Campaña</th>
              <th class="py-2 pr-3">Regalo</th>
              <th class="py-2 pr-3">Estado</th>
              <th class="py-2 pr-3 text-right">Acción</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="cupon in cupones" :key="cupon.id" class="border-b border-stone-800/60 text-stone-200">
              <td class="py-2 pr-3 font-mono font-bold text-birria-dorado">{{ cupon.codigo }}</td>
              <td class="py-2 pr-3">{{ cupon.campana_nombre }}</td>
              <td class="py-2 pr-3">{{ cupon.producto_regalo_nombre }}</td>
              <td class="py-2 pr-3">
                <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold" :class="claseEstadoCupon(cupon.estado)">
                  {{ cupon.estado }}
                </span>
              </td>
              <td class="py-2 pr-3 text-right">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 rounded-lg border border-stone-700 bg-stone-950 px-2 py-1 text-[10px] text-stone-300 hover:text-stone-100 cursor-pointer"
                  @click="copiarCodigo(cupon.codigo)"
                >
                  <Copy class="h-3 w-3" />
                  <span>Copiar</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
