<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { AlertTriangle, WifiOff } from '@lucide/vue'
import { fetchOrderAlerts } from '../services/notifications'
import { useAuthStore } from '../stores/auth'
import {
  calcularDiferenciaMxn,
  MENSAJE_CIERRE_GENERICO,
  type MotivoCierreAnticipado,
  useCajaStore,
} from '../stores/caja'
import { useOrdenesStore } from '../stores/ordenes'
import { useSystemStore } from '../stores/system'

const auth = useAuthStore()
const caja = useCajaStore()
const system = useSystemStore()
const ordenes = useOrdenesStore()
const pendientesPagoWhatsapp = ref(0)
const colaOffline = ref<'revisando' | 'revisada' | 'ilegible'>('revisando')
const cierreBloqueado = computed(() => colaOffline.value !== 'revisada' || ordenes.pendientesCount > 0)

// Form Abrir Turno
const horarioId = ref<number>(0)
const fondoInicial = ref('500.00')
const notasApertura = ref('')

// Form Movimiento
const movTipo = ref<'entrada' | 'retiro'>('retiro')
const movConcepto = ref('')
const movMonto = ref('')
const movPin = ref('')
const registrarComoGasto = ref(false)
const gastoCategoriaId = ref<number | null>(null)
const gastoTipoId = ref<number | null>(null)
const gastoPeriodicidadId = ref<number | null>(null)

// Form Cierre
const efectivoContado = ref('')
const notasCierre = ref('')
const cierreAnticipado = ref(false)
const motivoCierreAnticipado = ref<MotivoCierreAnticipado>('sin_producto')
const mensajePublicoCierre = ref('')

const requierePinMovimiento = computed(() => !auth.hasPermission('pos.caja.movimientos'))

const diferenciaEstimada = computed(() => {
  if (!caja.turnoActivo || !efectivoContado.value) return null
  return calcularDiferenciaMxn(caja.turnoActivo.resumen.efectivo_esperado_mxn, efectivoContado.value)
})

function inicializarDefaultsGasto() {
  const cat = caja.catalogosGasto
  if (!cat) return
  if (gastoCategoriaId.value === null && cat.gasto_categorias.length > 0) {
    gastoCategoriaId.value = cat.gasto_categorias[0].id
  }
  if (gastoTipoId.value === null && cat.gasto_tipos.length > 0) {
    const variable = cat.gasto_tipos.find((t) => t.nombre.toLowerCase() === 'variable')
    gastoTipoId.value = (variable ?? cat.gasto_tipos[0]).id
  }
  if (gastoPeriodicidadId.value === null && cat.periodicidades.length > 0) {
    const unico = cat.periodicidades.find((p) => p.nombre.toLowerCase() === 'único')
    gastoPeriodicidadId.value = (unico ?? cat.periodicidades[0]).id
  }
}

async function handleToggleRegistrarComoGasto() {
  if (registrarComoGasto.value && !caja.catalogosGasto) {
    await caja.cargarCatalogosGasto()
  }
  if (registrarComoGasto.value) {
    inicializarDefaultsGasto()
  }
}

onMounted(async () => {
  // Carga las ventas offline guardadas en este dispositivo: bloquean el cierre.
  ordenes
    .cargarPendientes()
    .then(() => (colaOffline.value = 'revisada'))
    .catch(() => (colaOffline.value = 'ilegible'))
  await Promise.all([caja.cargarHorarios(), caja.cargarTurnoActivo(), caja.cargarCatalogosGasto()])
  if (caja.turnoActivo) {
    await caja.cargarMovimientos(caja.turnoActivo.id)
  }
  inicializarDefaultsGasto()
  if (caja.horarios.length > 0 && horarioId.value === 0) {
    const vigente = caja.horarios.find((h) => h.es_vigente_ahora === true)
    horarioId.value = (vigente ?? caja.horarios[0]).id
  }
  if (caja.turnoActivo && auth.token) {
    try {
      const res = await fetchOrderAlerts(auth.token, auth.terminal?.id ?? null, null)
      pendientesPagoWhatsapp.value = res.data?.data.pendientes_pago_whatsapp ?? 0
    } catch {
      pendientesPagoWhatsapp.value = 0
    }
  }
})

const horarioSeleccionadoNoVigente = computed(() => {
  if (!horarioId.value) return false
  const elegido = caja.horarios.find((h) => h.id === horarioId.value)
  if (!elegido) return false
  if (elegido.es_vigente_ahora === true) return false
  return caja.horarios.some((h) => h.es_vigente_ahora === true) || elegido.es_vigente_ahora === false
})

async function handleAbrirTurno() {
  if (!horarioId.value) return
  await caja.abrirTurno(horarioId.value, fondoInicial.value, notasApertura.value)
}

async function handleMovimiento() {
  const gastoPayload =
    movTipo.value === 'retiro' &&
    registrarComoGasto.value &&
    gastoCategoriaId.value !== null &&
    gastoTipoId.value !== null &&
    gastoPeriodicidadId.value !== null
      ? {
          registrar_como_gasto: true,
          gasto_categoria_id: gastoCategoriaId.value,
          gasto_tipo_id: gastoTipoId.value,
          periodicidad_id: gastoPeriodicidadId.value,
        }
      : undefined

  const ok = await caja.registrarMovimiento(
    movTipo.value,
    movConcepto.value,
    movMonto.value,
    requierePinMovimiento.value ? movPin.value : undefined,
    gastoPayload,
  )
  if (ok) {
    movConcepto.value = ''
    movMonto.value = ''
    movPin.value = ''
    registrarComoGasto.value = false
  }
}

async function handleCerrarTurno() {
  if (cierreBloqueado.value) return
  const ok = await caja.cerrarTurno(
    efectivoContado.value,
    notasCierre.value,
    cierreAnticipado.value
      ? {
          cierre_anticipado: true,
          motivo_cierre_anticipado: motivoCierreAnticipado.value,
          mensaje_publico: mensajePublicoCierre.value.trim() || undefined,
        }
      : undefined,
  )
  if (ok) {
    efectivoContado.value = ''
    notasCierre.value = ''
    cierreAnticipado.value = false
    motivoCierreAnticipado.value = 'sin_producto'
    mensajePublicoCierre.value = ''
  }
}
</script>

<template>
  <section class="w-full max-w-4xl space-y-6">
    <p v-if="caja.error" class="rounded-xl border border-amber-700/60 bg-amber-950/60 px-4 py-3 text-sm text-amber-200">
      {{ caja.error }}
    </p>

    <!-- Resumen de último cierre -->
    <div
      v-if="caja.ultimoCierre && !caja.turnoActivo"
      class="rounded-2xl border border-emerald-700/40 bg-emerald-950/30 p-5 text-sm text-emerald-100"
    >
      <h2 class="font-bold text-emerald-300">Turno #{{ caja.ultimoCierre.id }} cerrado correctamente</h2>
      <p class="mt-1 tabular-nums">
        Esperado: ${{ caja.ultimoCierre.resumen.efectivo_esperado_mxn }} ·
        Contado: ${{ caja.ultimoCierre.resumen.efectivo_contado_cierre_mxn }} ·
        Diferencia: ${{ caja.ultimoCierre.resumen.diferencia_mxn }}
      </p>
      <p v-if="caja.ultimoCierre.cierre_anticipado" class="mt-2 text-xs font-semibold text-amber-200">
        Cierre anticipado informado al público: {{ caja.ultimoCierre.cierre_anticipado.mensaje_publico }}
      </p>
    </div>

    <div
      v-if="caja.requiereForzarDiaCerrado && !caja.turnoActivo"
      class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-600/60 bg-amber-950/50 p-4 text-sm text-amber-100"
    >
      <span>Hoy está marcado como día sin servicio en el calendario. ¿Deseas abrir turno de todas formas?</span>
      <button
        type="button"
        :disabled="caja.loading"
        class="min-h-10 rounded-xl border border-amber-500/70 bg-amber-700/80 px-4 text-xs font-bold text-amber-50 hover:bg-amber-700 cursor-pointer"
        @click="caja.abrirTurno(horarioId, fondoInicial, notasApertura, true)"
      >
        Abrir turno de todas formas
      </button>
    </div>

    <div
      v-if="!caja.turnoActivo && caja.turnoSinVerificar"
      data-testid="turno-sin-verificar"
      class="rounded-2xl border border-amber-500/50 bg-stone-900/95 p-6 shadow-xl"
    >
      <h2 class="text-xl font-bold text-stone-50">Turno abierto (sin verificar)</h2>
      <p class="mt-2 text-sm text-stone-300">
        No se pudo consultar al servidor. Puedes seguir vendiendo; los totales, los movimientos y el cierre
        se habilitan cuando vuelva la conexión.
      </p>
      <button
        type="button"
        :disabled="caja.loading"
        class="mt-4 min-h-12 rounded-xl border border-amber-500/60 bg-amber-950 px-5 text-sm font-semibold text-amber-100 cursor-pointer disabled:opacity-40"
        @click="caja.cargarTurnoActivo()"
      >
        Reintentar
      </button>
    </div>

    <!-- Sin turno abierto: Abrir Turno -->
    <div
      v-else-if="!caja.turnoActivo"
      class="rounded-2xl border border-birria-ambar/30 bg-stone-900/95 p-6 shadow-xl"
    >
      <h2 class="text-xl font-bold text-stone-50">Abrir Turno de Caja</h2>
      <p class="mt-1 text-xs text-stone-400">
        Terminal {{ auth.terminal?.codigo }} — Registra el fondo inicial para comenzar a cobrar.
      </p>

      <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="handleAbrirTurno">
        <div>
          <label for="horario" class="block text-xs font-medium text-stone-300">Horario Operativo</label>
          <select
            id="horario"
            v-model.number="horarioId"
            required
            class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
          >
            <option v-for="h in caja.horarios" :key="h.id" :value="h.id">
              {{ h.nombre }} ({{ h.hora_inicio.slice(0, 5) }} - {{ h.hora_fin.slice(0, 5) }}){{ h.es_vigente_ahora ? ' · Vigente hoy' : '' }}
            </option>
          </select>
          <p
            v-if="horarioSeleccionadoNoVigente"
            role="alert"
            class="mt-1.5 flex items-center gap-1.5 rounded-lg border border-amber-500/50 bg-amber-950/60 px-2.5 py-1.5 text-[11px] font-semibold text-amber-200"
          >
            <AlertTriangle class="h-3.5 w-3.5 shrink-0 text-amber-400" />
            <span>Este horario no aplica al día/hora actual. Verifica antes de abrir el turno.</span>
          </p>
        </div>

        <div>
          <label for="fondo" class="block text-xs font-medium text-stone-300">Fondo Inicial (MXN)</label>
          <input
            id="fondo"
            v-model="fondoInicial"
            type="number"
            step="0.01"
            min="0"
            required
            class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm tabular-nums text-stone-100"
          />
        </div>

        <div class="sm:col-span-2">
          <label for="notas-apertura" class="block text-xs font-medium text-stone-300">Notas (opcional)</label>
          <input
            id="notas-apertura"
            v-model="notasApertura"
            type="text"
            class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
          />
        </div>

        <div class="sm:col-span-2">
          <button
            type="submit"
            :disabled="caja.loading || !horarioId"
            class="min-h-12 w-full rounded-xl border border-birria-ambar/50 bg-birria-guinda px-5 py-3 text-sm font-bold text-amber-100 hover:bg-birria-guinda-dark disabled:opacity-50 cursor-pointer"
          >
            {{ caja.loading ? 'Abriendo turno...' : 'Abrir Turno de Caja' }}
          </button>
        </div>
      </form>
    </div>

    <!-- Con turno activo -->
    <template v-else>
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="rounded-2xl border border-stone-800 bg-stone-900 p-4">
          <p class="text-xs text-stone-400">Fondo inicial</p>
          <p class="mt-1 text-xl font-bold tabular-nums text-stone-100">
            ${{ caja.turnoActivo.resumen.fondo_inicial_mxn }}
          </p>
        </div>
        <div class="rounded-2xl border border-stone-800 bg-stone-900 p-4">
          <p class="text-xs text-stone-400">Ventas efectivo</p>
          <p class="mt-1 text-xl font-bold tabular-nums text-emerald-300">
            +${{ caja.turnoActivo.resumen.ventas_efectivo_mxn ?? '0.00' }}
          </p>
        </div>
        <div class="rounded-2xl border border-stone-800 bg-stone-900 p-4">
          <p class="text-xs text-stone-400">Tarjeta</p>
          <p class="mt-1 text-xl font-bold tabular-nums text-sky-300">
            ${{ caja.turnoActivo.resumen.ventas_tarjeta_mxn ?? '0.00' }}
          </p>
        </div>
        <div class="rounded-2xl border border-stone-800 bg-stone-900 p-4">
          <p class="text-xs text-stone-400">Transferencia</p>
          <p class="mt-1 text-xl font-bold tabular-nums text-indigo-300">
            ${{ caja.turnoActivo.resumen.ventas_transferencia_mxn ?? '0.00' }}
          </p>
        </div>
        <div class="rounded-2xl border border-stone-800 bg-stone-900 p-4">
          <p class="text-xs text-stone-400">Propinas (aparte)</p>
          <p class="mt-1 text-xl font-bold tabular-nums text-violet-300">
            ${{ caja.turnoActivo.resumen.propinas_efectivo_mxn ?? '0.00' }}
          </p>
          <p class="mt-0.5 text-[10px] text-stone-500">No suma al efectivo esperado</p>
        </div>
        <div class="rounded-2xl border border-stone-800 bg-stone-900 p-4">
          <p class="text-xs text-stone-400">Entradas</p>
          <p class="mt-1 text-xl font-bold tabular-nums text-emerald-400">
            +${{ caja.turnoActivo.resumen.total_entradas_mxn }}
          </p>
        </div>
        <div class="rounded-2xl border border-stone-800 bg-stone-900 p-4">
          <p class="text-xs text-stone-400">Retiros</p>
          <p class="mt-1 text-xl font-bold tabular-nums text-amber-400">
            -${{ caja.turnoActivo.resumen.total_retiros_mxn }}
          </p>
        </div>
        <div class="rounded-2xl border border-birria-ambar/40 bg-birria-guinda-dark/80 p-4">
          <p class="text-xs text-birria-dorado">Efectivo esperado</p>
          <p class="mt-1 text-xl font-bold tabular-nums text-amber-100">
            ${{ caja.turnoActivo.resumen.efectivo_esperado_mxn }}
          </p>
        </div>
      </div>

      <div class="grid gap-6 md:grid-cols-2">
        <!-- Registrar Movimiento -->
        <div class="rounded-2xl border border-stone-800 bg-stone-900/95 p-5">
          <h3 class="text-base font-bold text-stone-100">Registrar Entrada / Retiro</h3>
          <form class="mt-4 space-y-3" @submit.prevent="handleMovimiento">
            <div class="grid grid-cols-2 gap-2">
              <button
                type="button"
                class="min-h-11 rounded-xl border text-sm font-semibold cursor-pointer"
                :class="movTipo === 'entrada' ? 'border-emerald-500 bg-emerald-950 text-emerald-200' : 'border-stone-700 bg-stone-950 text-stone-400'"
                @click="movTipo = 'entrada'"
              >
                + Entrada
              </button>
              <button
                type="button"
                class="min-h-11 rounded-xl border text-sm font-semibold cursor-pointer"
                :class="movTipo === 'retiro' ? 'border-amber-500 bg-amber-950 text-amber-200' : 'border-stone-700 bg-stone-950 text-stone-400'"
                @click="movTipo = 'retiro'"
              >
                - Retiro
              </button>
            </div>

            <input
              v-model="movConcepto"
              type="text"
              required
              minlength="3"
              placeholder="Concepto (ej. Compra hielo)"
              class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
            />
            <input
              v-model="movMonto"
              type="number"
              step="0.01"
              min="0.01"
              required
              placeholder="Monto MXN"
              class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm tabular-nums text-stone-100"
            />
            <input
              v-if="requierePinMovimiento"
              v-model="movPin"
              type="password"
              required
              minlength="4"
              placeholder="PIN de supervisor (requerido para cajero)"
              class="min-h-11 w-full rounded-xl border border-amber-700/70 bg-stone-950 px-3 text-sm text-amber-100"
            />

            <div v-if="movTipo === 'retiro'" class="space-y-2 rounded-xl border border-stone-800 bg-stone-950/70 p-3">
              <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-stone-200">
                <input
                  v-model="registrarComoGasto"
                  type="checkbox"
                  class="h-4 w-4 rounded border-stone-600 bg-stone-900 text-amber-500"
                  @change="handleToggleRegistrarComoGasto"
                />
                <span>Registrar también como gasto en Finanzas</span>
              </label>

              <div v-if="registrarComoGasto" class="grid gap-2 pt-1 sm:grid-cols-3">
                <select
                  v-model="gastoCategoriaId"
                  required
                  aria-label="Categoría de gasto"
                  class="min-h-10 rounded-xl border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100"
                >
                  <option :value="null" disabled>Categoría</option>
                  <option v-for="c in caja.catalogosGasto?.gasto_categorias ?? []" :key="c.id" :value="c.id">
                    {{ c.nombre }}
                  </option>
                </select>
                <select
                  v-model="gastoTipoId"
                  required
                  aria-label="Tipo de gasto"
                  class="min-h-10 rounded-xl border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100"
                >
                  <option :value="null" disabled>Tipo</option>
                  <option v-for="t in caja.catalogosGasto?.gasto_tipos ?? []" :key="t.id" :value="t.id">
                    {{ t.nombre }}
                  </option>
                </select>
                <select
                  v-model="gastoPeriodicidadId"
                  required
                  aria-label="Periodicidad de gasto"
                  class="min-h-10 rounded-xl border border-stone-700 bg-stone-900 px-2.5 text-xs text-stone-100"
                >
                  <option :value="null" disabled>Periodicidad</option>
                  <option v-for="p in caja.catalogosGasto?.periodicidades ?? []" :key="p.id" :value="p.id">
                    {{ p.nombre }}
                  </option>
                </select>
              </div>
            </div>

            <button
              type="submit"
              :disabled="caja.loading"
              class="min-h-11 w-full rounded-xl bg-stone-800 px-4 text-sm font-semibold text-stone-100 hover:bg-stone-700 disabled:opacity-50 cursor-pointer"
            >
              {{ caja.loading ? 'Guardando...' : 'Guardar Movimiento' }}
            </button>
          </form>
        </div>

        <!-- Cerrar Turno -->
        <div class="rounded-2xl border border-stone-800 bg-stone-900/95 p-5">
          <h3 class="text-base font-bold text-stone-100">Arqueo y Cierre de Turno</h3>
          <p
            v-if="pendientesPagoWhatsapp > 0"
            class="mt-3 flex items-start gap-2 rounded-xl border border-amber-600/70 bg-amber-950/70 px-3 py-2 text-xs font-semibold text-amber-200"
          >
            <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-300" />
            <span>Hay {{ pendientesPagoWhatsapp }} comprobante(s) de WhatsApp pendiente(s) de validar en este turno. Revísalo(s) en la pestaña Órdenes antes de cerrar caja.</span>
          </p>
          <p
            v-if="ordenes.pendientesCount > 0 || colaOffline === 'ilegible'"
            data-testid="cierre-bloqueado"
            role="alert"
            class="mt-3 flex items-start gap-2 rounded-xl border border-red-700/70 bg-red-950/60 px-3 py-2 text-xs font-semibold text-red-200"
          >
            <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-red-300" />
            <span v-if="ordenes.pendientesCount > 0">No puedes cerrar el turno: hay {{ ordenes.pendientesCount }} venta(s) sin sincronizar en este dispositivo. Con conexión se envían solas cada 30 segundos; para no esperar, ve a la pestaña Órdenes y pulsa "Sync offline". Las rechazadas se descartan con PIN de supervisor.</span>
            <span v-else>No se pudieron revisar las ventas sin sincronizar de este dispositivo, así que no se puede cerrar el turno. Recarga la página.</span>
          </p>
          <form class="mt-4 space-y-3" @submit.prevent="handleCerrarTurno">
            <input
              v-model="efectivoContado"
              type="number"
              step="0.01"
              min="0"
              required
              placeholder="Efectivo contado en caja (MXN)"
              class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm tabular-nums text-stone-100"
            />
            <p v-if="diferenciaEstimada !== null" class="text-xs font-semibold tabular-nums text-birria-dorado">
              Diferencia estimada: ${{ diferenciaEstimada }}
            </p>
            <input
              v-model="notasCierre"
              type="text"
              placeholder="Notas de cierre (opcional)"
              class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
            />
            <div class="rounded-xl border border-stone-800 bg-stone-950/70 p-3 space-y-2.5">
              <label class="flex items-start gap-2.5 text-xs font-semibold text-stone-200 cursor-pointer">
                <input
                  v-model="cierreAnticipado"
                  type="checkbox"
                  class="mt-0.5 h-4 w-4 accent-birria-ambar"
                />
                <span>Finalizar turno anticipadamente (informar que ya no hay servicio hoy)</span>
              </label>

              <template v-if="cierreAnticipado">
                <p
                  v-if="!system.isOnline"
                  class="flex items-start gap-2 rounded-lg border border-amber-600/60 bg-amber-950/60 px-2.5 py-2 text-[11px] font-semibold text-amber-200"
                >
                  <WifiOff class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                  <span>Sin conexión: el cierre anticipado requiere internet para actualizar el Bot de WhatsApp y la Landing.</span>
                </p>

                <div>
                  <label class="mb-1 block text-[11px] font-semibold text-stone-400">Motivo</label>
                  <select
                    v-model="motivoCierreAnticipado"
                    class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
                  >
                    <option value="sin_producto">Sin producto</option>
                    <option value="cierre_temprano">Cierre temprano</option>
                    <option value="otro">Otro</option>
                  </select>
                </div>

                <div>
                  <div class="mb-1 flex items-center justify-between gap-2">
                    <label class="text-[11px] font-semibold text-stone-400">Mensaje público (Bot WhatsApp y Landing)</label>
                    <button
                      type="button"
                      class="text-[11px] font-bold text-birria-dorado hover:underline cursor-pointer"
                      @click="mensajePublicoCierre = MENSAJE_CIERRE_GENERICO"
                    >
                      Usar texto genérico
                    </button>
                  </div>
                  <textarea
                    v-model="mensajePublicoCierre"
                    rows="2"
                    maxlength="500"
                    :placeholder="MENSAJE_CIERRE_GENERICO"
                    class="w-full rounded-xl border border-stone-700 bg-stone-950 px-3 py-2 text-xs text-stone-100"
                  />
                </div>
              </template>
            </div>
            <button
              type="submit"
              :disabled="caja.loading || cierreBloqueado"
              class="min-h-11 w-full rounded-xl border border-birria-ambar/50 bg-birria-guinda px-4 text-sm font-bold text-amber-100 hover:bg-birria-guinda-dark disabled:opacity-50 cursor-pointer"
            >
              {{ caja.loading ? 'Cerrando...' : 'Cerrar Turno' }}
            </button>
          </form>
        </div>
      </div>

      <!-- Movimientos del turno en tiempo real -->
      <div class="rounded-2xl border border-stone-800 bg-stone-900/95 p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h3 class="text-base font-bold text-stone-100">Movimientos de caja del turno</h3>
          <button
            type="button"
            :disabled="caja.movimientosLoading"
            class="min-h-9 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs font-semibold text-stone-300 hover:bg-stone-800 disabled:opacity-50 cursor-pointer"
            @click="caja.cargarMovimientos()"
          >
            {{ caja.movimientosLoading ? 'Actualizando...' : 'Actualizar' }}
          </button>
        </div>

        <p v-if="caja.movimientos.length === 0" class="mt-3 text-xs text-stone-400">
          Sin entradas ni retiros registrados en este turno.
        </p>

        <div v-else class="mt-3 overflow-x-auto">
          <table class="w-full min-w-[480px] text-left text-xs">
            <thead>
              <tr class="border-b border-stone-800 text-stone-400">
                <th class="py-2 pr-3 font-semibold">Tipo</th>
                <th class="py-2 pr-3 font-semibold">Concepto</th>
                <th class="py-2 pr-3 font-semibold">Usuario</th>
                <th class="py-2 pr-3 font-semibold">Hora</th>
                <th class="py-2 text-right font-semibold">Monto</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-stone-800/70">
              <tr v-for="mov in caja.movimientos" :key="mov.id">
                <td class="py-2.5 pr-3">
                  <span
                    class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                    :class="
                      mov.tipo === 'entrada'
                        ? 'bg-emerald-950 text-emerald-300 border border-emerald-700/60'
                        : 'bg-amber-950 text-amber-300 border border-amber-700/60'
                    "
                  >
                    {{ mov.tipo }}
                  </span>
                </td>
                <td class="py-2.5 pr-3 text-stone-100">{{ mov.concepto }}</td>
                <td class="py-2.5 pr-3 text-stone-400">{{ mov.usuario?.nombre ?? '—' }}</td>
                <td class="py-2.5 pr-3 tabular-nums text-stone-400">
                  {{ mov.creado_en ? new Date(mov.creado_en).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }) : '—' }}
                </td>
                <td
                  class="py-2.5 text-right font-bold tabular-nums"
                  :class="mov.tipo === 'entrada' ? 'text-emerald-400' : 'text-amber-400'"
                >
                  {{ mov.tipo === 'entrada' ? '+' : '-' }}${{ mov.monto_mxn }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </section>
</template>
