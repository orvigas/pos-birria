<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  Calendar,
  CheckCircle2,
  CreditCard,
  DollarSign,
  Download,
  Mail,
  Package,
  RefreshCw,
  Send,
  Store,
  Trash2,
  TrendingDown,
  TrendingUp,
  Trophy,
  Wallet,
  WifiOff,
} from '@lucide/vue'
import { API_BASE_URL, apiFetch, ApiError, buildHeaders } from '../services/api'
import {
  enviarReportePorCorreo,
  TIPOS_REPORTE_CSV,
  type TipoReporteCsv,
} from '../services/reportes'
import { useAuthStore } from '../stores/auth'
import { useSystemStore } from '../stores/system'
import { fechaHoyMexicoCity, inicioMesMexicoCity, restarDiasMexicoCity } from '../utils/fechaMexicoCity'

interface ResumenFinanciero {
  periodo: { desde: string; hasta: string }
  pnl: {
    ordenes_cobradas: number
    ticket_promedio_mxn: string
    ventas_brutas_mxn?: string
    descuentos_mxn?: string
    ventas_totales_mxn: string
    costo_insumos_mxn: string
    utilidad_bruta_mxn: string
    mermas_mxn: string
    gastos_fijos_mxn: string
    gastos_variables_mxn: string
    gastos_totales_mxn: string
    utilidad_neta_mxn: string
    margen_neto_porcentaje: string
  }
  por_canal: Array<{ codigo: string; nombre: string; ordenes: number; total_mxn: string }>
  por_metodo_pago: Array<{ codigo: string; nombre: string; pagos: number; total_mxn: string }>
  top_productos: Array<{ producto_id: number; nombre: string; piezas: number; total_mxn: string }>
}

const auth = useAuthStore()
const system = useSystemStore()

const desde = ref(inicioMesMexicoCity())
const hasta = ref(fechaHoyMexicoCity())
const resumen = ref<ResumenFinanciero | null>(null)
const loading = ref(false)
const descargando = ref<string | null>(null)
const error = ref<string | null>(null)

const OPCIONES_CORREO: Array<{ id: TipoReporteCsv; label: string }> = [
  { id: 'resumen', label: 'Resumen P&L' },
  { id: 'ventas', label: 'Ventas' },
  { id: 'gastos', label: 'Gastos' },
  { id: 'mermas', label: 'Mermas' },
]

const tiposCorreo = ref<TipoReporteCsv[]>([...TIPOS_REPORTE_CSV])
const enviandoCorreo = ref(false)
const correoOk = ref<string | null>(null)
const correoError = ref<string | null>(null)

const correoUsuario = computed(() => (auth.usuario?.email ?? '').trim())
const puedeEnviarCorreo = computed(
  () =>
    system.isOnline &&
    Boolean(auth.token) &&
    correoUsuario.value.includes('@') &&
    tiposCorreo.value.length > 0 &&
    !enviandoCorreo.value,
)

const maxCanal = computed(() =>
  Math.max(1, ...(resumen.value?.por_canal.map((c) => Number(c.total_mxn)) ?? [1])),
)
const maxPago = computed(() =>
  Math.max(1, ...(resumen.value?.por_metodo_pago.map((m) => Number(m.total_mxn)) ?? [1])),
)

const utilidadPositiva = computed(() => Number(resumen.value?.pnl.utilidad_neta_mxn ?? 0) >= 0)

onMounted(() => {
  void cargarResumen()
})

function aplicarRango(tipo: 'hoy' | '7d' | 'mes'): void {
  const now = new Date()
  hasta.value = fechaHoyMexicoCity(now)
  if (tipo === 'hoy') {
    desde.value = fechaHoyMexicoCity(now)
  } else if (tipo === '7d') {
    desde.value = restarDiasMexicoCity(6, now)
  } else {
    desde.value = inicioMesMexicoCity(now)
  }
  void cargarResumen()
}

async function cargarResumen(): Promise<void> {
  if (!auth.token) return
  loading.value = true
  error.value = null
  try {
    const res = await apiFetch<{ data: ResumenFinanciero }>(
      `/finanzas/reportes/resumen?desde=${encodeURIComponent(desde.value)}&hasta=${encodeURIComponent(hasta.value)}`,
      { token: auth.token, terminalId: auth.terminal?.id },
    )
    resumen.value = res.data
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'No se pudo cargar el reporte financiero.'
  } finally {
    loading.value = false
  }
}

async function descargarCsv(tipo: 'resumen' | 'ventas' | 'gastos' | 'mermas'): Promise<void> {
  if (!auth.token || descargando.value) return
  descargando.value = tipo
  error.value = null
  try {
    const url = `${API_BASE_URL}/finanzas/reportes/exportar-csv?desde=${encodeURIComponent(desde.value)}&hasta=${encodeURIComponent(hasta.value)}&tipo=${tipo}`
    const response = await fetch(url, {
      headers: buildHeaders({ token: auth.token, terminalId: auth.terminal?.id ?? null }),
    })
    if (!response.ok) {
      throw new Error('No se pudo exportar el archivo CSV.')
    }
    const blob = await response.blob()
    const blobUrl = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = blobUrl
    link.download = `birrieria-${tipo}-${desde.value}-a-${hasta.value}.csv`
    document.body.appendChild(link)
    link.click()
    link.remove()
    URL.revokeObjectURL(blobUrl)
  } catch (err) {
    error.value = err instanceof Error ? err.message : 'Error al exportar CSV.'
  } finally {
    descargando.value = null
  }
}

function toggleTipoCorreo(tipo: TipoReporteCsv): void {
  correoOk.value = null
  correoError.value = null
  if (tiposCorreo.value.includes(tipo)) {
    tiposCorreo.value = tiposCorreo.value.filter((t) => t !== tipo)
  } else {
    tiposCorreo.value = [...tiposCorreo.value, tipo]
  }
}

function seleccionarTodosCorreo(): void {
  correoOk.value = null
  correoError.value = null
  tiposCorreo.value = [...TIPOS_REPORTE_CSV]
}

async function enviarCorreo(): Promise<void> {
  if (!auth.token || !puedeEnviarCorreo.value) return
  enviandoCorreo.value = true
  correoOk.value = null
  correoError.value = null
  try {
    const res = await enviarReportePorCorreo({
      desde: desde.value,
      hasta: hasta.value,
      tipos: tiposCorreo.value,
      token: auth.token,
      terminalId: auth.terminal?.id ?? null,
    })
    correoOk.value = `Reporte encolado para ${res.destinatario} (${res.tipos.join(', ')}). Llegará en unos segundos.`
  } catch (err) {
    correoError.value =
      err instanceof ApiError
        ? err.message
        : 'No se pudo enviar el reporte por correo. Intenta de nuevo.'
  } finally {
    enviandoCorreo.value = false
  }
}
</script>

<template>
  <div class="space-y-4">
    <!-- Filtros de Periodo y Exportación CSV -->
    <div class="flex flex-wrap items-end justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/95 p-4">
      <div class="flex flex-wrap items-end gap-2">
        <label class="text-[11px] text-stone-400">
          Desde
          <input v-model="desde" type="date" class="mt-1 block min-h-10 rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100" />
        </label>
        <label class="text-[11px] text-stone-400">
          Hasta
          <input v-model="hasta" type="date" class="mt-1 block min-h-10 rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100" />
        </label>
        <button type="button" :disabled="loading" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-birria-guinda px-3.5 text-xs font-bold text-amber-100 cursor-pointer disabled:opacity-50" @click="cargarResumen">
          <RefreshCw class="h-3.5 w-3.5 shrink-0" :class="loading ? 'animate-spin' : ''" />
          <span>{{ loading ? 'Cargando...' : 'Consultar' }}</span>
        </button>
        <div class="flex gap-1.5">
          <button type="button" class="inline-flex min-h-10 items-center gap-1 rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-[11px] text-stone-200 cursor-pointer" @click="aplicarRango('hoy')">
            <Calendar class="h-3.5 w-3.5 shrink-0 text-stone-400" />
            <span>Hoy</span>
          </button>
          <button type="button" class="inline-flex min-h-10 items-center gap-1 rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-[11px] text-stone-200 cursor-pointer" @click="aplicarRango('7d')">
            <Calendar class="h-3.5 w-3.5 shrink-0 text-stone-400" />
            <span>7 días</span>
          </button>
          <button type="button" class="inline-flex min-h-10 items-center gap-1 rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-[11px] text-stone-200 cursor-pointer" @click="aplicarRango('mes')">
            <Calendar class="h-3.5 w-3.5 shrink-0 text-stone-400" />
            <span>Mes</span>
          </button>
        </div>
      </div>

      <div class="flex flex-wrap gap-1.5">
        <button type="button" :disabled="descargando !== null" class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-emerald-700/60 bg-emerald-950/70 px-2.5 text-[11px] font-bold text-emerald-200 cursor-pointer" @click="descargarCsv('resumen')">
          <Download class="h-3.5 w-3.5 shrink-0" />
          <span>CSV P&amp;L</span>
        </button>
        <button type="button" :disabled="descargando !== null" class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-stone-700 bg-stone-950 px-2.5 text-[11px] text-stone-200 cursor-pointer" @click="descargarCsv('ventas')">
          <Download class="h-3.5 w-3.5 shrink-0" />
          <span>CSV Ventas</span>
        </button>
        <button type="button" :disabled="descargando !== null" class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-stone-700 bg-stone-950 px-2.5 text-[11px] text-stone-200 cursor-pointer" @click="descargarCsv('gastos')">
          <Download class="h-3.5 w-3.5 shrink-0" />
          <span>CSV Gastos</span>
        </button>
        <button type="button" :disabled="descargando !== null" class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-stone-700 bg-stone-950 px-2.5 text-[11px] text-stone-200 cursor-pointer" @click="descargarCsv('mermas')">
          <Download class="h-3.5 w-3.5 shrink-0" />
          <span>CSV Mermas</span>
        </button>
      </div>
    </div>

    <!-- Enviar a mi correo -->
    <section class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <Mail class="h-4 w-4 shrink-0 text-birria-dorado" />
          <div>
            <h3 class="text-xs font-bold text-stone-100">Enviar a mi correo</h3>
            <p class="text-[11px] text-stone-400">
              Incluye tabla resumen P&amp;L en HTML y los archivos CSV seleccionados.
            </p>
          </div>
        </div>
        <div class="flex items-center gap-2 text-[11px]">
          <span class="text-stone-400">Destinatario:</span>
          <span
            v-if="correoUsuario"
            class="rounded-lg border border-stone-700 bg-stone-950 px-2.5 py-1 font-mono text-stone-200"
          >
            {{ correoUsuario }}
          </span>
          <span v-else class="rounded-lg border border-amber-700/60 bg-amber-950/50 px-2.5 py-1 text-amber-200">
            Tu usuario no tiene correo registrado
          </span>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
          <button
            v-for="opt in OPCIONES_CORREO"
            :key="opt.id"
            type="button"
            class="inline-flex min-h-8 items-center gap-1.5 rounded-lg border px-2.5 text-[11px] font-medium transition cursor-pointer"
            :class="
              tiposCorreo.includes(opt.id)
                ? 'border-birria-dorado/70 bg-birria-guinda/30 text-amber-100'
                : 'border-stone-700 bg-stone-950 text-stone-400 hover:text-stone-200'
            "
            @click="toggleTipoCorreo(opt.id)"
          >
            <input
              type="checkbox"
              :checked="tiposCorreo.includes(opt.id)"
              class="pointer-events-none accent-amber-500"
              tabindex="-1"
            />
            <span>{{ opt.label }}</span>
          </button>
          <button
            type="button"
            class="inline-flex min-h-8 items-center rounded-lg border border-stone-700 bg-stone-950 px-2.5 text-[11px] text-stone-300 hover:border-stone-500 cursor-pointer"
            @click="seleccionarTodosCorreo"
          >
            Todos (4 CSV)
          </button>
        </div>

        <button
          type="button"
          :disabled="!puedeEnviarCorreo"
          class="inline-flex min-h-9 items-center gap-1.5 rounded-xl bg-birria-guinda px-3.5 text-xs font-bold text-amber-100 cursor-pointer disabled:cursor-not-allowed disabled:opacity-50"
          @click="enviarCorreo"
        >
          <WifiOff v-if="!system.isOnline" class="h-3.5 w-3.5 shrink-0" />
          <Send v-else class="h-3.5 w-3.5 shrink-0" />
          <span>
            {{
              !system.isOnline
                ? 'Requiere conexión'
                : enviandoCorreo
                  ? 'Enviando...'
                  : 'Enviar a mi correo'
            }}
          </span>
        </button>
      </div>

      <p
        v-if="correoOk"
        class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-700/60 bg-emerald-950/60 px-3 py-2 text-xs text-emerald-200"
      >
        <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-400" />
        <span>{{ correoOk }}</span>
      </p>
      <p
        v-if="correoError"
        class="rounded-xl border border-red-800/70 bg-red-950/60 px-3 py-2 text-xs text-red-200"
      >
        {{ correoError }}
      </p>
    </section>

    <p v-if="error" class="rounded-xl border border-red-800/70 bg-red-950/60 px-4 py-2.5 text-xs text-red-200">
      {{ error }}
    </p>

    <template v-if="resumen">
      <!-- Tarjetas KPI P&L -->
      <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <article class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4">
          <p class="inline-flex items-center gap-1.5 text-[11px] uppercase tracking-wider text-stone-400">
            <DollarSign class="h-3.5 w-3.5 shrink-0 text-emerald-400" />
            <span>Ventas</span>
          </p>
          <p class="mt-1 text-xl font-extrabold tabular-nums text-emerald-300">${{ resumen.pnl.ventas_totales_mxn }}</p>
          <p class="mt-0.5 text-[11px] text-stone-400">{{ resumen.pnl.ordenes_cobradas }} órdenes · Prom ${{ resumen.pnl.ticket_promedio_mxn }}</p>
          <p v-if="resumen.pnl.descuentos_mxn && Number(resumen.pnl.descuentos_mxn) > 0" class="mt-0.5 text-[10px] text-amber-300">
            Brutas ${{ resumen.pnl.ventas_brutas_mxn ?? resumen.pnl.ventas_totales_mxn }} · Descuentos/Promos −${{ resumen.pnl.descuentos_mxn }}
          </p>
        </article>
        <article class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4">
          <p class="inline-flex items-center gap-1.5 text-[11px] uppercase tracking-wider text-stone-400">
            <Package class="h-3.5 w-3.5 shrink-0 text-amber-400" />
            <span>Costo Insumos</span>
          </p>
          <p class="mt-1 text-xl font-extrabold tabular-nums text-amber-300">${{ resumen.pnl.costo_insumos_mxn }}</p>
          <p class="mt-0.5 text-[11px] text-stone-400">Bruta: ${{ resumen.pnl.utilidad_bruta_mxn }}</p>
        </article>
        <article class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4">
          <p class="inline-flex items-center gap-1.5 text-[11px] uppercase tracking-wider text-stone-400">
            <Trash2 class="h-3.5 w-3.5 shrink-0 text-orange-400" />
            <span>Mermas</span>
          </p>
          <p class="mt-1 text-xl font-extrabold tabular-nums text-orange-300">${{ resumen.pnl.mermas_mxn }}</p>
          <p class="mt-0.5 text-[11px] text-stone-400">Descontado de stock</p>
        </article>
        <article class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4">
          <p class="inline-flex items-center gap-1.5 text-[11px] uppercase tracking-wider text-stone-400">
            <Wallet class="h-3.5 w-3.5 shrink-0 text-red-400" />
            <span>Gastos</span>
          </p>
          <p class="mt-1 text-xl font-extrabold tabular-nums text-red-300">${{ resumen.pnl.gastos_totales_mxn }}</p>
          <p class="mt-0.5 text-[11px] text-stone-400">Fijos ${{ resumen.pnl.gastos_fijos_mxn }} · Var ${{ resumen.pnl.gastos_variables_mxn }}</p>
        </article>
        <article
          class="col-span-2 rounded-2xl border p-4 lg:col-span-1"
          :class="utilidadPositiva ? 'border-emerald-700/60 bg-emerald-950/30' : 'border-red-700/60 bg-red-950/30'"
        >
          <p class="inline-flex items-center gap-1.5 text-[11px] uppercase tracking-wider text-stone-300">
            <TrendingUp v-if="utilidadPositiva" class="h-3.5 w-3.5 shrink-0 text-emerald-300" />
            <TrendingDown v-else class="h-3.5 w-3.5 shrink-0 text-red-300" />
            <span>Utilidad Neta</span>
          </p>
          <p class="mt-1 text-xl font-extrabold tabular-nums" :class="utilidadPositiva ? 'text-emerald-300' : 'text-red-300'">
            ${{ resumen.pnl.utilidad_neta_mxn }}
          </p>
          <p class="mt-0.5 text-[11px] text-stone-300">Margen: {{ resumen.pnl.margen_neto_porcentaje }}%</p>
        </article>
      </div>

      <!-- Desglose Canal y Método de Pago -->
      <div class="grid gap-4 lg:grid-cols-2">
        <section class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3">
          <h3 class="inline-flex items-center gap-1.5 text-sm font-bold text-birria-dorado">
            <Store class="h-4 w-4 shrink-0" />
            <span>Ventas por Canal</span>
          </h3>
          <p v-if="resumen.por_canal.length === 0" class="text-xs text-stone-500">Sin ventas cobradas en el periodo.</p>
          <div v-for="c in resumen.por_canal" :key="c.codigo" class="space-y-1 text-xs">
            <div class="flex justify-between">
              <span class="font-semibold text-stone-200">{{ c.nombre }} ({{ c.ordenes }})</span>
              <span class="tabular-nums font-bold text-stone-100">${{ c.total_mxn }}</span>
            </div>
            <div class="h-2.5 w-full overflow-hidden rounded-full bg-stone-950">
              <div
                class="h-full rounded-full bg-birria-ambar transition-all"
                :style="{ width: `${Math.max(4, (Number(c.total_mxn) / maxCanal) * 100)}%` }"
              />
            </div>
          </div>
        </section>

        <section class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3">
          <h3 class="inline-flex items-center gap-1.5 text-sm font-bold text-birria-dorado">
            <CreditCard class="h-4 w-4 shrink-0" />
            <span>Cobros por Método de Pago</span>
          </h3>
          <p v-if="resumen.por_metodo_pago.length === 0" class="text-xs text-stone-500">Sin cobros registrados en el periodo.</p>
          <div v-for="mp in resumen.por_metodo_pago" :key="mp.codigo" class="space-y-1 text-xs">
            <div class="flex justify-between">
              <span class="font-semibold text-stone-200">{{ mp.nombre }} ({{ mp.pagos }})</span>
              <span class="tabular-nums font-bold text-stone-100">${{ mp.total_mxn }}</span>
            </div>
            <div class="h-2.5 w-full overflow-hidden rounded-full bg-stone-950">
              <div
                class="h-full rounded-full bg-emerald-500 transition-all"
                :style="{ width: `${Math.max(4, (Number(mp.total_mxn) / maxPago) * 100)}%` }"
              />
            </div>
          </div>
        </section>
      </div>

      <!-- Top 10 Productos -->
      <section class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3">
        <h3 class="inline-flex items-center gap-1.5 text-sm font-bold text-birria-dorado">
          <Trophy class="h-4 w-4 shrink-0" />
          <span>Top 10 Productos Vendidos</span>
        </h3>
        <p v-if="resumen.top_productos.length === 0" class="text-xs text-stone-500">Sin productos vendidos en el periodo.</p>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-left text-xs">
            <thead>
              <tr class="border-b border-stone-800 text-[11px] uppercase text-stone-400">
                <th class="py-2 pr-3">#</th>
                <th class="py-2 pr-3">Producto</th>
                <th class="py-2 pr-3 text-right">Piezas</th>
                <th class="py-2 text-right">Ingreso MXN</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(p, idx) in resumen.top_productos" :key="`${p.producto_id}-${p.nombre}`" class="border-b border-stone-800/60">
                <td class="py-2 pr-3 text-stone-500 tabular-nums">{{ idx + 1 }}</td>
                <td class="py-2 pr-3 font-semibold text-stone-100">{{ p.nombre }}</td>
                <td class="py-2 pr-3 text-right tabular-nums text-stone-300">{{ p.piezas }}</td>
                <td class="py-2 text-right font-bold tabular-nums text-birria-dorado">${{ p.total_mxn }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
