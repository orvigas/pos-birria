<script setup lang="ts">
import { onMounted, ref } from 'vue'
import {
  extractMapsUrl,
  imprimirTicketHtml,
  imprimirWebSerial,
  loadPrinterSettings,
  savePrinterSettings,
  type PrinterSettings,
} from '../services/printer'
import { useCajaStore } from '../stores/caja'
import { centavosAPesos, pesosACentavos, useOrdenesStore, type OrdenDetalle, type PagoInput } from '../stores/ordenes'

const ordenesStore = useOrdenesStore()
const cajaStore = useCajaStore()

const printerSettings = ref<PrinterSettings>(loadPrinterSettings())
const showPrinterConfig = ref(false)

function updatePrinterSettings(): void {
  savePrinterSettings(printerSettings.value)
}

const mensaje = ref<string | null>(null)
const ordenCancelando = ref<OrdenDetalle | null>(null)
const motivoId = ref<number | null>(null)
const pinAutorizacion = ref('')
const reingresaStock = ref(true)
const detalleCancelacion = ref('')

const ordenCobrando = ref<OrdenDetalle | null>(null)
const metodoPagoId = ref<number | null>(null)
const montoRecibido = ref('')
const referenciaPago = ref('')

onMounted(async () => {
  await ordenesStore.hidratarCatalogosPos()
  await ordenesStore.sincronizarCatalogosPos()
  await ordenesStore.cargarOrdenes(cajaStore.turnoActivo?.id)
})

function abrirCancelacion(orden: OrdenDetalle): void {
  ordenCancelando.value = orden
  const primero = ordenesStore.catalogos.motivos_cancelacion[0]
  motivoId.value = primero?.id ?? null
  reingresaStock.value = primero?.reingresa_stock_default ?? false
  pinAutorizacion.value = ''
  detalleCancelacion.value = ''
}

async function confirmarCancelacion(): Promise<void> {
  if (!ordenCancelando.value || motivoId.value === null) return
  try {
    await ordenesStore.cancelarOrden(
      ordenCancelando.value.id,
      motivoId.value,
      pinAutorizacion.value,
      reingresaStock.value,
      detalleCancelacion.value,
    )
    mensaje.value = `Orden ${ordenCancelando.value.folio} cancelada.`
    ordenCancelando.value = null
  } catch {
    // El error queda visible en ordenesStore.error
  }
}

function abrirCobro(orden: OrdenDetalle): void {
  ordenCobrando.value = orden
  const efectivo = ordenesStore.catalogos.metodos_pago.find((m) => m.es_efectivo) ?? ordenesStore.catalogos.metodos_pago[0]
  metodoPagoId.value = efectivo?.id ?? null
  montoRecibido.value = orden.total_mxn
  referenciaPago.value = ''
}

async function confirmarCobro(): Promise<void> {
  if (!ordenCobrando.value || metodoPagoId.value === null) return
  const metodo = ordenesStore.catalogos.metodos_pago.find((m) => m.id === metodoPagoId.value)
  const pagos: PagoInput[] = [
    {
      metodo_pago_id: metodoPagoId.value,
      monto_mxn: ordenCobrando.value.total_mxn,
      monto_recibido_mxn: metodo?.es_efectivo ? montoRecibido.value || ordenCobrando.value.total_mxn : ordenCobrando.value.total_mxn,
      referencia: referenciaPago.value.trim() || undefined,
    },
  ]
  try {
    const cobrada = await ordenesStore.registrarPagos(ordenCobrando.value.id, pagos)
    mensaje.value = `Orden ${cobrada.folio} cobrada ($${cobrada.total_mxn}).`
    ordenCobrando.value = null
  } catch {
    // Error visible en ordenesStore.error
  }
}

async function imprimirEscPos(orden: OrdenDetalle): Promise<void> {
  try {
    const ok = await imprimirWebSerial(orden, printerSettings.value)
    if (!ok) {
      imprimirTicketHtml(orden, printerSettings.value)
    }
  } catch {
    imprimirTicketHtml(orden, printerSettings.value)
  }
}

async function sincronizarAhora(): Promise<void> {
  const count = await ordenesStore.sincronizarPendientes()
  mensaje.value = count > 0 ? `Se sincronizaron ${count} venta(s) offline.` : 'No hay ventas pendientes por sincronizar.'
  await ordenesStore.cargarOrdenes(cajaStore.turnoActivo?.id)
}
</script>

<template>
  <section class="w-full max-w-5xl space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <div>
        <h2 class="text-base font-bold text-stone-100">Órdenes del Turno</h2>
        <p class="text-xs text-stone-400">Comandas abiertas, cobradas, cancelaciones con PIN y cola offline.</p>
      </div>
      <div class="flex items-center gap-2">
        <button
          v-if="ordenesStore.pendientesCount > 0"
          type="button"
          :disabled="ordenesStore.syncing"
          class="min-h-11 rounded-xl border border-amber-500/60 bg-amber-950 px-3.5 text-xs font-bold text-amber-200 cursor-pointer"
          @click="sincronizarAhora"
        >
          {{ ordenesStore.syncing ? 'Sincronizando...' : `Sync offline (${ordenesStore.pendientesCount})` }}
        </button>
        <button
          type="button"
          class="min-h-11 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-amber-200 cursor-pointer"
          @click="showPrinterConfig = !showPrinterConfig"
        >
          🖨️ {{ printerSettings.paperWidth }}
        </button>
        <button
          type="button"
          :disabled="ordenesStore.loading"
          class="min-h-11 rounded-xl border border-stone-700 bg-stone-800 px-3.5 text-xs font-semibold text-stone-200 cursor-pointer"
          @click="ordenesStore.cargarOrdenes(cajaStore.turnoActivo?.id)"
        >
          Actualizar
        </button>
      </div>
    </div>

    <div
      v-if="showPrinterConfig"
      class="rounded-2xl border border-birria-ambar/40 bg-stone-900/95 p-4 text-xs text-stone-200 space-y-3"
    >
      <div class="flex items-center justify-between">
        <strong class="text-birria-dorado">Configuración de Impresora Térmica</strong>
        <button type="button" class="text-stone-400 hover:text-stone-200 cursor-pointer" @click="showPrinterConfig = false">
          Cerrar
        </button>
      </div>
      <div class="grid gap-3 sm:grid-cols-2 md:grid-cols-5">
        <label class="block space-y-1">
          <span class="text-stone-400">Ancho rollo</span>
          <select
            v-model="printerSettings.paperWidth"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            @change="updatePrinterSettings"
          >
            <option value="58mm">58mm (32 cols)</option>
            <option value="80mm">80mm (48 cols)</option>
          </select>
        </label>
        <label class="block space-y-1">
          <span class="text-stone-400">Método al cobrar</span>
          <select
            v-model="printerSettings.printMethod"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            @change="updatePrinterSettings"
          >
            <option value="html">Navegador / Bluetooth</option>
            <option value="webserial">ESC/POS USB (WebSerial)</option>
          </select>
        </label>
        <label class="block space-y-1">
          <span class="text-stone-400">Fuente ESC/POS</span>
          <select
            v-model="printerSettings.escPosFont"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            @change="updatePrinterSettings"
          >
            <option value="A">Font A (Normal)</option>
            <option value="B">Font B (Compacta)</option>
          </select>
        </label>
        <label class="block space-y-1">
          <span class="text-stone-400">Baud rate USB</span>
          <select
            v-model.number="printerSettings.baudRate"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            @change="updatePrinterSettings"
          >
            <option :value="9600">9600</option>
            <option :value="19200">19200</option>
            <option :value="38400">38400</option>
            <option :value="115200">115200</option>
          </select>
        </label>
        <div class="flex flex-col justify-center gap-2 pt-3">
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input v-model="printerSettings.autoCut" type="checkbox" @change="updatePrinterSettings" />
            <span>Corte automático</span>
          </label>
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input v-model="printerSettings.autoPrintOnCharge" type="checkbox" @change="updatePrinterSettings" />
            <span>Imprimir al cobrar</span>
          </label>
        </div>
      </div>
    </div>

    <p v-if="mensaje" class="rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">
      {{ mensaje }}
    </p>
    <p v-if="ordenesStore.error" class="rounded-xl border border-red-700/60 bg-red-950/50 px-4 py-2.5 text-xs text-red-200">
      {{ ordenesStore.error }}
    </p>

    <div v-if="ordenesStore.ordenes.length === 0" class="rounded-2xl border border-stone-800 bg-stone-900/60 p-8 text-center text-sm text-stone-400">
      Aún no hay órdenes registradas en este turno.
    </div>

    <div v-else class="space-y-3">
      <article
        v-for="orden in ordenesStore.ordenes"
        :key="orden.id"
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <span class="font-mono text-sm font-bold text-birria-dorado">{{ orden.folio }}</span>
            <span class="ml-2 text-xs text-stone-400">
              {{ orden.canal_venta?.nombre }}{{ orden.mesa ? ` · ${orden.mesa.nombre}` : '' }}
              {{ orden.referencia_cliente ? ` · ${orden.referencia_cliente}` : '' }}
            </span>
          </div>
          <div class="flex items-center gap-2">
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase"
              :class="
                orden.estado?.codigo === 'COBRADA'
                  ? 'bg-emerald-950 text-emerald-300 border border-emerald-700/50'
                  : orden.estado?.codigo === 'CANCELADA'
                    ? 'bg-red-950 text-red-300 border border-red-700/50'
                    : 'bg-amber-950 text-amber-300 border border-amber-700/50'
              "
            >
              {{ orden.estado?.nombre }}
            </span>
            <span class="text-base font-extrabold tabular-nums text-stone-100">${{ orden.total_mxn }}</span>
          </div>
        </div>

        <ul class="space-y-1 text-xs text-stone-300">
          <li v-for="item in orden.items" :key="item.id" class="flex justify-between" :class="item.estado === 'cancelado' ? 'line-through text-stone-500' : ''">
            <span>{{ item.cantidad }}x {{ item.nombre_snapshot }}</span>
            <span class="tabular-nums">${{ item.subtotal_mxn }}</span>
          </li>
        </ul>

        <div
          v-if="orden.notas"
          class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-stone-800 bg-stone-950/70 px-3 py-2 text-xs text-stone-300"
        >
          <span class="break-words">{{ orden.notas }}</span>
          <a
            v-if="extractMapsUrl(orden.notas)"
            :href="extractMapsUrl(orden.notas) ?? '#'"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex min-h-8 items-center rounded-lg border border-emerald-700/60 bg-emerald-950/70 px-2.5 text-[11px] font-bold text-emerald-300 hover:bg-emerald-900/70"
          >
            📍 Abrir en Maps
          </a>
        </div>

        <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-stone-800">
          <button
            v-if="orden.estado?.codigo === 'ABIERTA' || orden.estado?.codigo === 'EN_COCINA'"
            type="button"
            class="min-h-10 rounded-xl bg-emerald-700 px-3.5 text-xs font-bold text-white hover:bg-emerald-600 cursor-pointer"
            @click="abrirCobro(orden)"
          >
            Cobrar
          </button>
          <button
            type="button"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-700 cursor-pointer"
            @click="imprimirTicketHtml(orden, printerSettings)"
          >
            Ticket {{ printerSettings.paperWidth }}
          </button>
          <button
            type="button"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-700 cursor-pointer"
            @click="imprimirEscPos(orden)"
          >
            ESC/POS USB
          </button>
          <button
            v-if="orden.estado?.codigo !== 'CANCELADA'"
            type="button"
            class="ml-auto min-h-10 rounded-xl border border-red-800/70 bg-red-950/60 px-3 text-xs font-semibold text-red-200 hover:bg-red-900/60 cursor-pointer"
            @click="abrirCancelacion(orden)"
          >
            Cancelar (PIN)
          </button>
        </div>
      </article>
    </div>

    <!-- Modal Cobro Orden Abierta -->
    <div v-if="ordenCobrando" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
      <div class="w-full max-w-md rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-4">
        <h3 class="text-base font-bold text-stone-100">Cobrar {{ ordenCobrando.folio }}</h3>
        <p class="text-2xl font-extrabold text-birria-dorado tabular-nums">${{ ordenCobrando.total_mxn }} MXN</p>

        <div class="space-y-3">
          <label class="block text-xs text-stone-300">
            Método de pago
            <select v-model="metodoPagoId" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100">
              <option v-for="mp in ordenesStore.catalogos.metodos_pago" :key="mp.id" :value="mp.id">
                {{ mp.nombre }}
              </option>
            </select>
          </label>

          <label class="block text-xs text-stone-300">
            Monto recibido (Efectivo)
            <input v-model="montoRecibido" type="number" step="0.01" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>

          <p class="text-xs text-emerald-300">
            Cambio: ${{ centavosAPesos(Math.max(0, pesosACentavos(montoRecibido) - pesosACentavos(ordenCobrando.total_mxn))) }}
          </p>

          <label class="block text-xs text-stone-300">
            Referencia (Tarjeta / Transferencia)
            <input v-model="referenciaPago" type="text" placeholder="Ej. AUTH-1234" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>
        </div>

        <div class="flex justify-end gap-2">
          <button type="button" class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs text-stone-300 cursor-pointer" @click="ordenCobrando = null">
            Cancelar
          </button>
          <button type="button" :disabled="ordenesStore.loading" class="min-h-11 rounded-xl bg-emerald-700 px-5 text-xs font-bold text-white cursor-pointer" @click="confirmarCobro">
            Confirmar Cobro
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Cancelación con PIN -->
    <div v-if="ordenCancelando" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
      <div class="w-full max-w-md rounded-2xl border border-red-800/60 bg-stone-900 p-5 space-y-4">
        <h3 class="text-base font-bold text-red-200">Cancelar {{ ordenCancelando.folio }}</h3>
        <div class="space-y-3">
          <label class="block text-xs text-stone-300">
            Motivo de cancelación
            <select v-model="motivoId" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100">
              <option v-for="m in ordenesStore.catalogos.motivos_cancelacion" :key="m.id" :value="m.id">
                {{ m.nombre }}
              </option>
            </select>
          </label>
          <label class="flex items-center gap-2 text-xs text-stone-200">
            <input v-model="reingresaStock" type="checkbox" class="h-4 w-4" />
            Reingresar insumos al stock (Fase 2)
          </label>
          <label class="block text-xs text-stone-300">
            Detalle opcional
            <input v-model="detalleCancelacion" type="text" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>
          <label class="block text-xs text-stone-300">
            PIN de Supervisor
            <input v-model="pinAutorizacion" type="password" inputmode="numeric" placeholder="••••" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>
        </div>
        <div class="flex justify-end gap-2">
          <button type="button" class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs text-stone-300 cursor-pointer" @click="ordenCancelando = null">
            Volver
          </button>
          <button type="button" :disabled="ordenesStore.loading || pinAutorizacion.length < 4" class="min-h-11 rounded-xl bg-red-700 px-5 text-xs font-bold text-white cursor-pointer disabled:opacity-50" @click="confirmarCancelacion">
            Autorizar Cancelación
          </button>
        </div>
      </div>
    </div>
  </section>
</template>
