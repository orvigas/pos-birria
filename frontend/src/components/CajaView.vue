<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { AlertTriangle } from 'lucide-vue-next'
import { fetchOrderAlerts } from '../services/notifications'
import { useAuthStore } from '../stores/auth'
import { calcularDiferenciaMxn, useCajaStore } from '../stores/caja'

const auth = useAuthStore()
const caja = useCajaStore()
const pendientesPagoWhatsapp = ref(0)

// Form Abrir Turno
const horarioId = ref<number>(0)
const fondoInicial = ref('500.00')
const notasApertura = ref('')

// Form Movimiento
const movTipo = ref<'entrada' | 'retiro'>('retiro')
const movConcepto = ref('')
const movMonto = ref('')
const movPin = ref('')

// Form Cierre
const efectivoContado = ref('')
const notasCierre = ref('')

const requierePinMovimiento = computed(() => !auth.hasPermission('pos.caja.movimientos'))

const diferenciaEstimada = computed(() => {
  if (!caja.turnoActivo || !efectivoContado.value) return null
  return calcularDiferenciaMxn(caja.turnoActivo.resumen.efectivo_esperado_mxn, efectivoContado.value)
})

onMounted(async () => {
  await Promise.all([caja.cargarHorarios(), caja.cargarTurnoActivo()])
  if (caja.horarios.length > 0 && horarioId.value === 0) {
    horarioId.value = caja.horarios[0].id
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

async function handleAbrirTurno() {
  if (!horarioId.value) return
  await caja.abrirTurno(horarioId.value, fondoInicial.value, notasApertura.value)
}

async function handleMovimiento() {
  const ok = await caja.registrarMovimiento(
    movTipo.value,
    movConcepto.value,
    movMonto.value,
    requierePinMovimiento.value ? movPin.value : undefined,
  )
  if (ok) {
    movConcepto.value = ''
    movMonto.value = ''
    movPin.value = ''
  }
}

async function handleCerrarTurno() {
  const ok = await caja.cerrarTurno(efectivoContado.value, notasCierre.value)
  if (ok) {
    efectivoContado.value = ''
    notasCierre.value = ''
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
    </div>

    <!-- Sin turno abierto: Abrir Turno -->
    <div
      v-if="!caja.turnoActivo"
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
              {{ h.nombre }} ({{ h.hora_inicio.slice(0, 5) }} - {{ h.hora_fin.slice(0, 5) }})
            </option>
          </select>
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
          <p class="text-xs text-stone-400">Fondo Inicial</p>
          <p class="mt-1 text-xl font-bold tabular-nums text-stone-100">
            ${{ caja.turnoActivo.resumen.fondo_inicial_mxn }}
          </p>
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
          <p class="text-xs text-birria-dorado">Efectivo Esperado</p>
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
            <button
              type="submit"
              :disabled="caja.loading"
              class="min-h-11 w-full rounded-xl border border-birria-ambar/50 bg-birria-guinda px-4 text-sm font-bold text-amber-100 hover:bg-birria-guinda-dark disabled:opacity-50 cursor-pointer"
            >
              {{ caja.loading ? 'Cerrando...' : 'Cerrar Turno' }}
            </button>
          </form>
        </div>
      </div>
    </template>
  </section>
</template>
