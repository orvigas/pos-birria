<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import {
  AlertTriangle,
  Ban,
  Banknote,
  CheckCircle2,
  ClipboardList,
  Minus,
  Plus,
  Printer,
  RefreshCw,
  Search,
  SearchX,
  ShoppingBag,
  Ticket,
  Trash2,
  X,
} from '@lucide/vue'
import { imprimirTicket, loadPrinterSettings } from '../services/printer'
import AvisoCambio from './AvisoCambio.vue'
import CobroEfectivo from './CobroEfectivo.vue'
import MetodosPago from './MetodosPago.vue'
import CajaResumenBarra from './CajaResumenBarra.vue'
import { useAuthStore } from '../stores/auth'
import { useCajaStore } from '../stores/caja'
import { useCatalogoStore, type ProductoEnMenu } from '../stores/catalogo'
import { centavosAPesos, faltaReferencia, pesosACentavos, useOrdenesStore, type OrdenDetalle, type PagoInput } from '../stores/ordenes'
import { useSystemStore } from '../stores/system'

const auth = useAuthStore()
const caja = useCajaStore()
const catalogo = useCatalogoStore()
const ordenes = useOrdenesStore()
const system = useSystemStore()

const aviso = ref<string | null>(null)
const avisoImpresion = ref<string | null>(null)
const ultimaOrdenCobrada = ref<OrdenDetalle | null>(null)
const reimprimiendo = ref(false)
const togglingAgotadoId = ref<number | null>(null)
const productoConfig = ref<ProductoEnMenu | null>(null)
const modalConfigError = ref<string | null>(null)
const customNombre = ref('')
const customPrecio = ref('')
const customPin = ref('')
const modsSeleccionados = ref<number[]>([])
const opcionesComboSel = ref<Record<number, number[]>>({})

const modalCobro = ref(false)
watch(modalCobro, (abierto) => system.marcarCobro('catalogo', abierto))
onUnmounted(() => system.marcarCobro('catalogo', false))
const pagoMetodo1 = ref<number | null>(null)
const pagoMonto1 = ref('')
const pagoRecibido1 = ref('')
const pagoRef1 = ref('')
const pagoMixto = ref(false)
const pagoMetodo2 = ref<number | null>(null)
const pagoRef2 = ref('')
const cuponInput = ref('')
/** Bajo 1024 px la comanda es una hoja que se abre desde la barra de cobro. */
const comandaAbierta = ref(false)
const cambioPorEntregar = ref<{ cambio: string; detalle: string } | null>(null)
const articulos = computed(() => ordenes.carrito.reduce((n, i) => n + i.cantidad, 0))
const faltaMesa = computed(() => Boolean(ordenes.canalActual?.requiere_mesa) && ordenes.mesaId === null)
const esEfectivo = computed(
  () => ordenes.catalogos.metodos_pago.find((m) => m.id === pagoMetodo1.value)?.es_efectivo ?? false,
)
// La venta nueva retira la hoja vacía y el cambio de la anterior
watch(articulos, (n, antes) => {
  if (n === 0) comandaAbierta.value = false
  else if (antes === 0) cambioPorEntregar.value = null
})

function cobrarDesdeBarra(): void {
  // La mesa se elige en la comanda: abrir el cobro sin ella solo mostraría el bloqueo
  if (faltaMesa.value) comandaAbierta.value = true
  else abrirModalCobro()
}

async function onAplicarCupon(): Promise<void> {
  if (!system.isOnline || !cuponInput.value.trim()) return
  try {
    await ordenes.aplicarCupon(cuponInput.value)
    cuponInput.value = ''
  } catch {
    // Error expuesto en ordenes.cuponError
  }
}

function onQuitarCupon(): void {
  cuponInput.value = ''
  ordenes.quitarCupon()
}

onMounted(async () => {
  catalogo.iniciarReloj()
  await Promise.all([catalogo.hidratarDesdeDexie(), ordenes.hidratarCatalogosPos()])
  await catalogo.inicializarMenuPorTurno(caja.turnoActivo?.horario_id)
  await Promise.all([catalogo.sincronizarCatalogo(), ordenes.sincronizarCatalogosPos()])
  await catalogo.inicializarMenuPorTurno(caja.turnoActivo?.horario_id)
})

onUnmounted(() => {
  catalogo.detenerReloj()
})

watch(
  [
    () => caja.turnoActivo?.horario_id,
    () => catalogo.catalogoVersion,
    () => catalogo.menuVigenteIds.join(','),
  ],
  ([nuevoHorarioId], [viejoHorarioId]) => {
    const cambioHorario = Boolean(nuevoHorarioId) && nuevoHorarioId !== viejoHorarioId
    void catalogo.inicializarMenuPorTurno(nuevoHorarioId ?? undefined, cambioHorario || catalogo.menuVigenteIds.length > 0)
  },
)

const totalTexto = computed(() => centavosAPesos(ordenes.totalesCarrito.totalCentavos))
// En pago mixto el segundo monto es el saldo del total: la suma siempre cuadra
const pagoMonto2 = computed(() =>
  centavosAPesos(Math.max(0, ordenes.totalesCarrito.totalCentavos - pesosACentavos(pagoMonto1.value))),
)
// La suma aplicada debe ser igual al total; el cambio se expresa en el monto recibido
const montoInvalido = computed(() => {
  const primero = pesosACentavos(pagoMonto1.value)
  const total = ordenes.totalesCarrito.totalCentavos
  // Vacío = se recibe justo lo aplicado; un 0 capturado sí cuenta
  if (esEfectivo.value && String(pagoRecibido1.value) !== '' && pesosACentavos(pagoRecibido1.value) < primero) return true
  return pagoMixto.value ? primero <= 0 || primero >= total : primero !== total
})
const avisoCobroIncompleto = computed(() => {
  if (ordenes.canalActual?.requiere_mesa && ordenes.mesaId === null) return 'Elige una mesa para este canal.'
  const metodos = ordenes.catalogos.metodos_pago
  if (faltaReferencia(metodos, pagoMetodo1.value, pagoRef1.value)) return 'Captura la referencia del pago.'
  if (pagoMixto.value && faltaReferencia(metodos, pagoMetodo2.value, pagoRef2.value)) {
    return 'Captura la referencia del segundo pago.'
  }
  return null
})
// En pago único el monto aplicado no se captura: es el total vigente
watch(totalTexto, (total, antes) => {
  if (pagoMixto.value) return
  pagoMonto1.value = total
  if (pagoRecibido1.value === antes) pagoRecibido1.value = total
})
// En mixto "Recibido" sigue al monto 1 (sin cambio falso) hasta que se capture otro
watch([pagoMonto1, pagoMixto], ([monto, mixto], [, eraMixto]) => {
  if (mixto) {
    pagoRecibido1.value = monto
  } else if (eraMixto) {
    pagoMonto1.value = totalTexto.value
    pagoRecibido1.value = totalTexto.value
  }
})

const modificadoresDisponibles = computed(() => catalogo.snapshot?.modificadores ?? [])

const puedeCambiarDisponibilidad = computed(() =>
  auth.hasPermission('catalogo.productos.disponibilidad'),
)

const pidePin = computed(() => !auth.hasPermission('pos.ordenes.cancelar'))

async function toggleAgotadoProducto(prod: ProductoEnMenu): Promise<void> {
  if (!system.isOnline || togglingAgotadoId.value !== null) return
  togglingAgotadoId.value = prod.id
  aviso.value = null
  try {
    const nuevoEstado = !prod.agotado_hoy
    const ok = await catalogo.toggleAgotadoHoy(prod.id, nuevoEstado)
    if (ok) {
      aviso.value = nuevoEstado
        ? `"${prod.nombre}" marcado como 86 Agotado por hoy.`
        : `"${prod.nombre}" marcado como Disponible nuevamente.`
    }
  } finally {
    togglingAgotadoId.value = null
  }
}

function seleccionarProducto(prod: ProductoEnMenu): void {
  if (prod.agotado_hoy) return
  aviso.value = null
  const necesitaModal =
    prod.tipo === 'especial' || prod.combo_grupos.length > 0 || prod.modificador_ids.length > 0

  if (!necesitaModal) {
    ordenes.agregarAlCarrito({
      producto_id: prod.id,
      nombre: prod.nombre,
      menu_id: prod.menu_id,
      menu_nombre: prod.menu_nombre,
      cantidad: 1,
      precio_unitario_mxn: prod.precio_efectivo_mxn,
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })
    return
  }

  productoConfig.value = prod
  modalConfigError.value = null
  customNombre.value = ''
  customPrecio.value = ''
  customPin.value = ''
  modsSeleccionados.value = []
  opcionesComboSel.value = {}
  for (const g of prod.combo_grupos) {
    opcionesComboSel.value[g.id] = []
  }
}

function cerrarModalConfig(): void {
  productoConfig.value = null
  modalConfigError.value = null
  customPin.value = ''
}

function conteoOpcionGrupo(grupoId: number, productoId: number): number {
  return (opcionesComboSel.value[grupoId] ?? []).filter((id) => id === productoId).length
}

function toggleOpcionGrupo(grupoId: number, productoId: number, maxRequerido: number): void {
  modalConfigError.value = null
  const arr = opcionesComboSel.value[grupoId] ?? []
  if (arr.length < maxRequerido) {
    opcionesComboSel.value[grupoId] = [...arr, productoId]
  } else {
    opcionesComboSel.value[grupoId] = [...arr.slice(1), productoId]
  }
}

function confirmarConfigProducto(): void {
  const prod = productoConfig.value
  if (!prod) return
  modalConfigError.value = null

  if (prod.tipo === 'especial') {
    if (!customNombre.value.trim() || pesosACentavos(customPrecio.value) <= 0) {
      modalConfigError.value = 'Ingresa una descripción y un precio válido.'
      return
    }
    if (pidePin.value) {
      if (customPin.value.length < 4) {
        modalConfigError.value = 'Ingresa el PIN de supervisor.'
        return
      }
      ordenes.pinAutorizacion = customPin.value
    }
    ordenes.agregarAlCarrito({
      producto_id: prod.id,
      nombre: customNombre.value.trim(),
      menu_id: null,
      cantidad: 1,
      precio_unitario_mxn: centavosAPesos(pesosACentavos(customPrecio.value)),
      nombre_custom: customNombre.value.trim(),
      precio_unitario_custom_mxn: centavosAPesos(pesosACentavos(customPrecio.value)),
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })
    cerrarModalConfig()
    return
  }

  let extraCents = 0
  const modNombres: string[] = []
  for (const mid of modsSeleccionados.value) {
    const m = modificadoresDisponibles.value.find((x) => x.id === mid)
    if (m) {
      extraCents += pesosACentavos(m.precio_extra_mxn)
      modNombres.push(m.nombre)
    }
  }

  const opciones: Array<{ grupo_id: number; producto_id: number; nombre: string; precio_extra_mxn: string }> = []
  for (const g of prod.combo_grupos) {
    const sel = opcionesComboSel.value[g.id] ?? []
    if (sel.length !== g.cantidad_requerida) {
      modalConfigError.value = `Selecciona ${g.cantidad_requerida} opción(es) en "${g.nombre}" (llevas ${sel.length}).`
      return
    }
    for (const opId of sel) {
      const op = g.opciones.find((o) => o.producto_id === opId)
      if (op) {
        extraCents += pesosACentavos(op.precio_extra_mxn)
        opciones.push({
          grupo_id: g.id,
          producto_id: op.producto_id,
          nombre: op.nombre,
          precio_extra_mxn: op.precio_extra_mxn,
        })
      }
    }
  }

  const precioUnitCents = pesosACentavos(prod.precio_efectivo_mxn) + extraCents
  ordenes.agregarAlCarrito({
    producto_id: prod.id,
    nombre: prod.nombre,
    menu_id: prod.menu_id,
    menu_nombre: prod.menu_nombre,
    cantidad: 1,
    precio_unitario_mxn: centavosAPesos(precioUnitCents),
    modificador_ids: [...modsSeleccionados.value],
    modificadores_nombres: modNombres,
    opciones_combo: opciones,
  })
  cerrarModalConfig()
}

function abrirModalCobro(): void {
  const efectivo = ordenes.catalogos.metodos_pago.find((m) => m.es_efectivo) ?? ordenes.catalogos.metodos_pago[0]
  const tarjeta = ordenes.catalogos.metodos_pago.find((m) => !m.es_efectivo) ?? ordenes.catalogos.metodos_pago[0]
  pagoMetodo1.value = efectivo?.id ?? null
  pagoMonto1.value = totalTexto.value
  pagoRecibido1.value = totalTexto.value
  pagoRef1.value = ''
  pagoMixto.value = false
  pagoMetodo2.value = tarjeta?.id ?? null
  pagoRef2.value = ''
  ordenes.error = null
  modalCobro.value = true
}

async function guardarComandaAbierta(): Promise<void> {
  try {
    const res = await ordenes.enviarOrden()
    aviso.value = res.encoladaOffline
      ? 'Sin conexión: comanda guardada en cola offline.'
      : `Comanda abierta ${res.orden?.folio} registrada.`
  } catch {
    // El store deja el motivo en ordenes.error; esto cubre lo que no haya pasado por él
    ordenes.error ||= 'No se pudo registrar la venta.'
  }
}

async function confirmarCobroInmediato(): Promise<void> {
  if (pagoMetodo1.value === null) return
  // Siempre dos decimales, para que el servidor no trunque distinto a lo validado aquí
  const monto1 = centavosAPesos(pesosACentavos(pagoMonto1.value))
  // Solo el efectivo tiene «recibido» propio: un billete tocado antes no viaja con tarjeta
  const recibido1 =
    !esEfectivo.value || String(pagoRecibido1.value) === ''
      ? monto1
      : centavosAPesos(pesosACentavos(pagoRecibido1.value))
  const vuelto = pesosACentavos(recibido1) - pesosACentavos(monto1)
  const pagos: PagoInput[] = [
    {
      metodo_pago_id: pagoMetodo1.value,
      monto_mxn: monto1,
      monto_recibido_mxn: recibido1,
      referencia: pagoRef1.value.trim() || undefined,
    },
  ]
  if (pagoMixto.value && pagoMetodo2.value !== null && pesosACentavos(pagoMonto2.value) > 0) {
    pagos.push({
      metodo_pago_id: pagoMetodo2.value,
      monto_mxn: pagoMonto2.value,
      monto_recibido_mxn: pagoMonto2.value,
      referencia: pagoRef2.value.trim() || undefined,
    })
  }
  try {
    const res = await ordenes.enviarOrden(pagos)
    modalCobro.value = false
    cambioPorEntregar.value =
      vuelto > 0
        ? {
            cambio: centavosAPesos(vuelto),
            detalle: res.orden ? `Venta ${res.orden.folio} cobrada` : 'Venta guardada sin conexión',
          }
        : null
    if (res.encoladaOffline) {
      avisoImpresion.value = null
      aviso.value = 'Sin conexión: venta cobrada encolada en Dexie para sincronización automática.'
    } else if (res.orden) {
      ultimaOrdenCobrada.value = res.orden
      avisoImpresion.value = null
      aviso.value = `Venta ${res.orden.folio} cobrada ($${res.orden.total_mxn}).`
      // La venta ya está cobrada: un fallo al imprimir se avisa aparte
      try {
        const settings = loadPrinterSettings()
        if (settings.autoPrintOnCharge) {
          const printRes = await imprimirTicket(res.orden, settings)
          if (!printRes.ok || printRes.fallbackUsed) {
            avisoImpresion.value = printRes.message ?? 'No se pudo imprimir el ticket automáticamente.'
          }
        }
      } catch {
        avisoImpresion.value = 'No se pudo imprimir el ticket automáticamente.'
      }
    }
  } catch {
    ordenes.error ||= 'No se pudo registrar la venta.'
  }
}

async function reimprimirUltimoTicket(): Promise<void> {
  if (!ultimaOrdenCobrada.value) return
  reimprimiendo.value = true
  try {
    const settings = loadPrinterSettings()
    const printRes = await imprimirTicket(ultimaOrdenCobrada.value, settings)
    if (!printRes.ok || printRes.fallbackUsed) {
      avisoImpresion.value = printRes.message ?? 'No se pudo reimprimir el ticket.'
    } else {
      avisoImpresion.value = null
      aviso.value = printRes.message ?? `Ticket ${ultimaOrdenCobrada.value.folio} reimpreso.`
    }
  } finally {
    reimprimiendo.value = false
  }
}
</script>

<template>
  <section class="grid w-full max-w-6xl gap-4 pb-24 lg:grid-cols-3 lg:pb-0">
    <!-- Columna Catálogo (2/3) -->
    <div class="min-w-0 space-y-4 lg:col-span-2">
      <CajaResumenBarra />
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
        <div class="relative min-w-48 flex-1">
          <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" />
          <input
            v-model="catalogo.busqueda"
            type="search"
            placeholder="Buscar producto o combo..."
            class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 pl-9 pr-3.5 text-sm text-stone-100 focus:border-birria-ambar focus:outline-none"
          />
        </div>
        <button
          type="button"
          :disabled="catalogo.loading"
          class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-birria-ambar/40 bg-birria-guinda px-4 text-xs font-bold text-amber-100 cursor-pointer disabled:opacity-50"
          @click="catalogo.sincronizarCatalogo"
        >
          <RefreshCw class="h-3.5 w-3.5 shrink-0" :class="catalogo.loading ? 'animate-spin' : ''" />
          <span>{{ catalogo.loading ? 'Sync...' : 'Sincronizar' }}</span>
        </button>
      </div>

      <p v-if="aviso" class="flex items-start gap-2 rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">
        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-emerald-300" />
        <span>{{ aviso }}</span>
      </p>
      <div
        v-if="avisoImpresion"
        class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-600/70 bg-amber-950/60 px-4 py-2.5 text-xs text-amber-100"
      >
        <div class="flex items-start gap-2">
          <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-300" />
          <span>{{ avisoImpresion }}</span>
        </div>
        <button
          v-if="ultimaOrdenCobrada"
          type="button"
          :disabled="reimprimiendo"
          class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-amber-500/60 bg-amber-900/70 px-3 text-xs font-bold text-amber-100 hover:bg-amber-800/80 cursor-pointer disabled:opacity-50"
          @click="reimprimirUltimoTicket"
        >
          <Printer class="h-3.5 w-3.5 shrink-0" />
          <span>{{ reimprimiendo ? 'Imprimiendo...' : 'Reimprimir ticket' }}</span>
        </button>
      </div>
      <p v-if="ordenes.error || catalogo.error" class="flex items-start gap-2 rounded-xl border border-amber-700/60 bg-amber-950/50 px-4 py-2.5 text-xs text-amber-200">
        <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-300" />
        <span>{{ ordenes.error || catalogo.error }}</span>
      </p>
      <label v-if="ordenes.requiereAutorizacion" class="flex flex-wrap items-center gap-2 rounded-xl border border-stone-700 bg-stone-900 px-4 py-2.5 text-xs text-stone-300">
        <span>Autorización de supervisor (requiere conexión)</span>
        <input v-model="ordenes.pinAutorizacion" type="password" inputmode="numeric" autocomplete="off" maxlength="16" placeholder="PIN de supervisor" class="min-h-11 rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
      </label>

      <!-- Selector de Menús -->
      <nav v-if="catalogo.menusDisponibles.length > 0" class="flex flex-wrap gap-2" aria-label="Menús del catálogo">
        <button
          type="button"
          class="min-h-11 rounded-xl border px-3.5 text-xs font-bold cursor-pointer transition"
          :class="catalogo.menuSeleccionadoId === null ? 'border-birria-dorado bg-birria-dorado/20 text-birria-dorado' : 'border-stone-700 bg-stone-900 text-stone-300 hover:border-stone-500'"
          @click="catalogo.seleccionarMenu(null)"
        >
          Todos los menús
        </button>
        <button
          v-for="menu in catalogo.menusDisponibles"
          :key="menu.id"
          type="button"
          class="flex min-h-11 items-center gap-2 rounded-xl border px-3.5 text-xs font-bold cursor-pointer transition"
          :class="catalogo.menuSeleccionadoId === menu.id ? 'border-birria-dorado bg-birria-dorado/20 text-birria-dorado' : 'border-stone-700 bg-stone-900 text-stone-300 hover:border-stone-500'"
          @click="catalogo.seleccionarMenu(menu.id)"
        >
          <span>{{ menu.nombre }}</span>
          <span
            v-if="menu.es_vigente"
            class="rounded-full bg-emerald-950/90 px-1.5 py-0.5 text-[10px] font-bold uppercase text-emerald-300 border border-emerald-700/60"
          >
            Vigente
          </span>
          <span class="rounded bg-stone-800 px-1.5 py-0.5 text-[10px] tabular-nums text-stone-400">
            {{ menu.total_productos }}
          </span>
        </button>
      </nav>

      <!-- Selector de Categorías -->
      <nav class="flex flex-wrap gap-2" aria-label="Categorías del catálogo">
        <button
          type="button"
          class="min-h-11 rounded-xl border px-4 text-sm font-semibold cursor-pointer"
          :class="catalogo.categoriaSeleccionadaId === null ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
          @click="catalogo.categoriaSeleccionadaId = null"
        >
          Todos
        </button>
        <button
          v-for="cat in catalogo.categorias"
          :key="cat.id"
          type="button"
          class="min-h-11 rounded-xl border px-4 text-sm font-semibold cursor-pointer"
          :class="catalogo.categoriaSeleccionadaId === cat.id ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
          @click="catalogo.categoriaSeleccionadaId = cat.id"
        >
          {{ cat.nombre }}
        </button>
      </nav>

      <div v-if="catalogo.gruposPorMenu.length === 0" class="flex flex-col items-center gap-2 rounded-2xl border border-stone-800 bg-stone-900/60 p-8 text-center text-sm text-stone-400">
        <SearchX class="h-7 w-7 text-stone-500" />
        <p>No hay productos disponibles para los filtros seleccionados.</p>
      </div>

      <div v-else class="space-y-5">
        <section
          v-for="grupo in catalogo.gruposPorMenu"
          :key="grupo.key"
          class="space-y-2.5"
        >
          <header class="flex items-center justify-between gap-2 border-b border-stone-800 pb-1.5">
            <div class="flex items-center gap-2">
              <h3 class="text-xs font-extrabold uppercase tracking-wider text-stone-200">
                {{ grupo.nombre }}
              </h3>
              <span
                v-if="grupo.es_vigente"
                class="rounded-full border border-emerald-700/60 bg-emerald-950/80 px-2 py-0.5 text-[10px] font-bold uppercase text-emerald-300"
              >
                Vigente
              </span>
            </div>
            <span class="text-[11px] tabular-nums text-stone-400">
              {{ grupo.productos.length }} {{ grupo.productos.length === 1 ? 'producto' : 'productos' }}
            </span>
          </header>

          <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <div
              v-for="prod in grupo.productos"
              :key="`${grupo.key}-${prod.id}`"
              class="flex min-h-28 flex-col justify-between rounded-2xl border p-3.5 transition"
              :class="prod.agotado_hoy ? 'border-red-900/70 bg-stone-950/80 opacity-85' : 'border-stone-800 bg-stone-900/95 hover:border-birria-ambar/60'"
            >
              <button
                type="button"
                :disabled="prod.agotado_hoy"
                class="flex flex-1 flex-col justify-between text-left active:scale-[0.98] transition"
                :class="prod.agotado_hoy ? 'cursor-not-allowed' : 'cursor-pointer'"
                @click="seleccionarProducto(prod)"
              >
                <div>
                  <div class="flex items-start justify-between gap-1.5">
                    <span class="text-sm font-bold leading-snug" :class="prod.agotado_hoy ? 'text-stone-400 line-through' : 'text-stone-100'">
                      {{ prod.nombre }}
                    </span>
                    <span v-if="prod.agotado_hoy" class="shrink-0 rounded border border-red-700/70 bg-red-950/90 px-1.5 py-0.5 text-[10px] font-bold uppercase text-red-200">
                      86 Agotado
                    </span>
                    <span v-else-if="prod.tipo === 'combo'" class="shrink-0 rounded bg-amber-950 px-1.5 py-0.5 text-[10px] font-bold uppercase text-birria-dorado">Combo</span>
                    <span v-else-if="prod.tipo === 'especial'" class="shrink-0 rounded bg-stone-800 px-1.5 py-0.5 text-[10px] font-bold uppercase text-stone-300">Custom</span>
                  </div>
                </div>
                <span class="mt-2 text-base font-extrabold tabular-nums" :class="prod.agotado_hoy ? 'text-stone-500' : 'text-birria-dorado'">
                  {{ prod.tipo === 'especial' ? 'Precio libre' : `$${prod.precio_efectivo_mxn}` }}
                </span>
              </button>

              <button
                v-if="puedeCambiarDisponibilidad && prod.tipo !== 'especial'"
                type="button"
                :disabled="!system.isOnline || togglingAgotadoId === prod.id"
                class="mt-2.5 inline-flex min-h-9 w-full items-center justify-center gap-1.5 rounded-xl border px-2.5 text-[11px] font-bold transition cursor-pointer disabled:cursor-not-allowed disabled:opacity-45"
                :class="prod.agotado_hoy ? 'border-emerald-700/70 bg-emerald-950/70 text-emerald-200 hover:bg-emerald-900/70' : 'border-stone-700 bg-stone-800/80 text-stone-300 hover:border-red-700/60 hover:text-red-200'"
                @click.stop="toggleAgotadoProducto(prod)"
              >
                <CheckCircle2 v-if="prod.agotado_hoy" class="h-3.5 w-3.5 shrink-0" />
                <Ban v-else class="h-3.5 w-3.5 shrink-0" />
                <span>{{ prod.agotado_hoy ? 'Disponible' : '86 Agotado' }}</span>
              </button>
            </div>
          </div>
        </section>
      </div>
    </div>

    <!-- Columna Carrito / Comanda (1/3) -->
    <div v-if="comandaAbierta" class="fixed inset-0 z-40 bg-black/70 lg:hidden" @click="comandaAbierta = false"></div>
    <aside
      data-testid="comanda"
      class="flex flex-col gap-4 border-stone-800 p-4 max-lg:fixed max-lg:inset-x-0 max-lg:bottom-0 max-lg:z-45 max-lg:max-h-[88dvh] max-lg:overflow-y-auto max-lg:rounded-t-2xl max-lg:border-t max-lg:bg-stone-900 lg:sticky lg:top-2 lg:h-[calc(100dvh-7.5rem)] lg:min-h-96 lg:self-start lg:rounded-2xl lg:border lg:bg-stone-900/95"
      :class="comandaAbierta ? '' : 'max-lg:hidden'"
    >
      <button
        type="button"
        class="min-h-11 w-full shrink-0 rounded-xl border border-stone-700 text-sm font-semibold text-stone-200 cursor-pointer lg:hidden"
        @click="comandaAbierta = false"
      >
        Seguir agregando
      </button>
      <div class="flex flex-col gap-3 lg:min-h-0 lg:flex-1">
        <div class="flex items-center justify-between">
          <h2 class="inline-flex items-center gap-1.5 text-sm font-bold uppercase tracking-wider text-birria-dorado">
            <ShoppingBag class="h-4 w-4 shrink-0" />
            <span>Comanda Actual</span>
          </h2>
          <button v-if="ordenes.carrito.length > 0" type="button" class="inline-flex items-center gap-1 text-xs text-stone-400 hover:text-red-300 cursor-pointer" @click="ordenes.limpiarCarrito">
            <Trash2 class="h-3.5 w-3.5 shrink-0" />
            <span>Limpiar</span>
          </button>
        </div>

        <div class="grid grid-cols-2 gap-2">
          <select v-model="ordenes.canalVentaId" class="min-h-10 rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100">
            <option v-for="c in ordenes.catalogos.canales_venta" :key="c.id" :value="c.id">{{ c.nombre }}</option>
          </select>
          <select v-if="ordenes.canalActual?.requiere_mesa" v-model="ordenes.mesaId" class="min-h-10 rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100">
            <option :value="null">Elegir mesa...</option>
            <option v-for="m in ordenes.catalogos.mesas" :key="m.id" :value="m.id">{{ m.nombre }}</option>
          </select>
          <input
            v-else
            v-model="ordenes.referenciaCliente"
            type="text"
            placeholder="Nombre cliente"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
          />
        </div>

        <div v-if="ordenes.carrito.length === 0" class="flex flex-col items-center gap-2 rounded-xl border border-dashed border-stone-800 p-6 text-center text-xs text-stone-500">
          <ShoppingBag class="h-6 w-6 text-stone-600" />
          <p>Toca productos del catálogo para armar la orden.</p>
        </div>

        <ul v-else class="space-y-2 pr-1 lg:min-h-0 lg:flex-1 lg:overflow-y-auto">
          <li v-for="item in ordenes.carrito" :key="item.uid" class="rounded-xl border border-stone-800 bg-stone-950/80 p-2.5 text-xs">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="font-bold text-stone-100">{{ item.nombre }}</p>
                <p v-if="item.menu_nombre" class="text-[10px] font-medium text-stone-400">{{ item.menu_nombre }}</p>
                <p v-if="item.modificadores_nombres.length" class="text-[11px] text-amber-300">+ {{ item.modificadores_nombres.join(', ') }}</p>
                <p v-if="item.opciones_combo.length" class="text-[11px] text-stone-400">
                  {{ item.opciones_combo.map((o) => o.nombre).join(' · ') }}
                </p>
              </div>
              <span class="font-bold tabular-nums text-birria-dorado">
                ${{ centavosAPesos(pesosACentavos(item.precio_unitario_mxn) * item.cantidad) }}
              </span>
            </div>
            <div class="mt-2 flex items-center gap-2">
              <button type="button" aria-label="Disminuir cantidad" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-stone-700 bg-stone-900 font-bold cursor-pointer" @click="ordenes.actualizarCantidad(item.uid, -1)">
                <Minus class="h-3.5 w-3.5 shrink-0" />
              </button>
              <span class="w-6 text-center font-bold tabular-nums">{{ item.cantidad }}</span>
              <button type="button" aria-label="Aumentar cantidad" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-stone-700 bg-stone-900 font-bold cursor-pointer" @click="ordenes.actualizarCantidad(item.uid, 1)">
                <Plus class="h-3.5 w-3.5 shrink-0" />
              </button>
            </div>
          </li>
        </ul>
      </div>

      <div class="shrink-0 space-y-3 border-t border-stone-800 pt-3">
        <!-- Cupón promocional (Exclusivamente ONLINE) -->
        <div class="space-y-1.5 rounded-xl border border-stone-800 bg-stone-950/70 p-2.5 text-xs">
          <div class="flex items-center justify-between gap-2">
            <span class="inline-flex items-center gap-1.5 font-semibold text-stone-300">
              <Ticket class="h-3.5 w-3.5 text-birria-dorado shrink-0" />
              <span>Cupón promocional</span>
            </span>
            <span v-if="!system.isOnline" class="text-[10px] font-semibold text-amber-400">Solo online</span>
          </div>

          <div v-if="ordenes.cuponAplicado" class="flex items-center justify-between gap-2 rounded-lg border border-emerald-700/60 bg-emerald-950/40 px-2.5 py-2">
            <div class="min-w-0">
              <p class="font-bold text-emerald-300">{{ ordenes.cuponAplicado.codigo }}</p>
              <p class="truncate text-[11px] text-emerald-200/90">
                Regalo: {{ ordenes.cuponAplicado.producto_regalo_nombre }} (−${{ ordenes.cuponAplicado.descuento_mxn }})
              </p>
            </div>
            <button
              type="button"
              aria-label="Quitar cupón"
              class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-emerald-800 text-emerald-300 hover:bg-emerald-900/50 cursor-pointer"
              @click="onQuitarCupon"
            >
              <X class="h-3.5 w-3.5" />
            </button>
          </div>

          <template v-else>
            <div class="flex gap-1.5">
              <input
                v-model="cuponInput"
                type="text"
                :disabled="!system.isOnline || ordenes.validandoCupon || ordenes.carrito.length === 0"
                placeholder="Ej. CLUB-XXXX"
                class="min-h-9 min-w-0 flex-1 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs uppercase text-stone-100 disabled:cursor-not-allowed disabled:opacity-50"
                @keyup.enter="onAplicarCupon"
              />
              <button
                type="button"
                :disabled="!system.isOnline || ordenes.validandoCupon || !cuponInput.trim() || ordenes.carrito.length === 0"
                class="min-h-9 rounded-lg border border-birria-ambar/70 bg-birria-guinda px-3 text-xs font-bold text-amber-100 cursor-pointer disabled:cursor-not-allowed disabled:opacity-40"
                @click="onAplicarCupon"
              >
                {{ ordenes.validandoCupon ? '...' : 'Aplicar' }}
              </button>
            </div>
            <p v-if="!system.isOnline" class="text-[11px] text-amber-400/90">
              Los cupones requieren conexión a internet.
            </p>
            <p v-else-if="ordenes.cuponError" class="text-[11px] text-red-400">
              {{ ordenes.cuponError }}
            </p>
          </template>
        </div>

        <div class="flex items-center justify-between text-base font-extrabold">
          <span>Total</span>
          <span class="tabular-nums text-birria-dorado">${{ totalTexto }} MXN</span>
        </div>

        <p v-if="ordenes.avisoPrecios" role="status" data-testid="aviso-precios" class="rounded-xl border border-amber-700/60 bg-amber-950/60 px-3 py-2 text-xs text-amber-200">
          {{ ordenes.avisoPrecios }}
        </p>
        <p v-if="ordenes.error && !modalCobro" role="alert" data-testid="error-carrito" class="rounded-xl border border-red-700/60 bg-red-950/60 px-3 py-2 text-xs text-red-200">
          {{ ordenes.error }}
        </p>

        <div class="grid grid-cols-2 gap-2">
          <button
            type="button"
            :disabled="ordenes.carrito.length === 0 || ordenes.loading"
            class="inline-flex min-h-12 items-center justify-center gap-1.5 rounded-xl border border-stone-700 bg-stone-800 px-2 text-xs font-bold text-stone-200 cursor-pointer disabled:opacity-40"
            @click="guardarComandaAbierta"
          >
            <ClipboardList class="h-4 w-4 shrink-0" />
            <span>Comanda Abierta</span>
          </button>
          <button
            type="button"
            :disabled="ordenes.carrito.length === 0 || ordenes.loading"
            class="inline-flex min-h-12 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-2 text-xs font-bold text-white hover:bg-emerald-600 cursor-pointer disabled:opacity-40"
            @click="abrirModalCobro"
          >
            <Banknote class="h-4 w-4 shrink-0" />
            <span>Cobrar Ahora</span>
          </button>
        </div>
      </div>
    </aside>

    <div
      data-testid="barra-cobro"
      class="fixed inset-x-0 bottom-0 z-30 flex gap-2 border-t border-stone-700 bg-stone-950 p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:hidden"
    >
      <button
        type="button"
        data-testid="barra-comanda"
        class="flex min-h-14 flex-1 flex-col items-start justify-center rounded-xl border border-stone-700 bg-stone-900 px-4 cursor-pointer"
        @click="comandaAbierta = true"
      >
        <span class="text-xs text-stone-300">{{ articulos }} art. · Ver comanda</span>
        <span class="text-lg font-extrabold tabular-nums text-birria-dorado">${{ totalTexto }}</span>
      </button>
      <button
        type="button"
        data-testid="barra-cobrar"
        :disabled="ordenes.carrito.length === 0 || ordenes.loading"
        class="min-h-14 flex-1 rounded-xl bg-emerald-700 text-base font-extrabold text-white cursor-pointer disabled:opacity-40"
        @click="cobrarDesdeBarra"
      >
        Cobrar
      </button>
    </div>

    <AvisoCambio v-if="cambioPorEntregar" v-bind="cambioPorEntregar" @cerrar="cambioPorEntregar = null" />

    <!-- Modal Configurar Producto / Combo / Custom -->
    <div
      v-if="productoConfig"
      role="dialog"
      aria-modal="true"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
    >
      <div class="w-full max-w-md max-h-[90dvh] overflow-y-auto rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-4">
        <div class="flex items-start justify-between gap-2">
          <h3 class="text-base font-bold text-stone-100">{{ productoConfig.nombre }}</h3>
          <button
            type="button"
            aria-label="Cerrar"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-stone-700 text-stone-400 hover:text-stone-100 cursor-pointer"
            @click="cerrarModalConfig"
          >
            <X class="h-4 w-4" />
          </button>
        </div>

        <template v-if="productoConfig.tipo === 'especial'">
          <input v-model="customNombre" type="text" placeholder="Descripción del pedido especial" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          <input v-model="customPrecio" type="number" step="0.01" placeholder="Precio MXN" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          <template v-if="pidePin">
            <input v-model="customPin" type="password" inputmode="numeric" autocomplete="off" maxlength="16" placeholder="PIN de supervisor" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
            <p class="text-xs text-amber-300/80">El precio libre requiere conexión a internet para validar el PIN.</p>
          </template>
        </template>

        <template v-else>
          <div v-if="productoConfig.modificador_ids.length > 0" class="space-y-1.5">
            <p class="text-xs font-semibold text-stone-300">Modificadores</p>
            <label
              v-for="mod in modificadoresDisponibles.filter((m) => productoConfig?.modificador_ids.includes(m.id))"
              :key="mod.id"
              class="flex items-center justify-between rounded-xl border border-stone-800 bg-stone-950 px-3 py-2 text-xs"
            >
              <span class="flex items-center gap-2">
                <input v-model="modsSeleccionados" type="checkbox" :value="mod.id" />
                {{ mod.nombre }}
              </span>
              <span class="text-birria-dorado">+${{ mod.precio_extra_mxn }}</span>
            </label>
          </div>

          <div v-for="grupo in productoConfig.combo_grupos" :key="grupo.id" class="space-y-1.5">
            <div class="flex flex-wrap items-baseline justify-between gap-1">
              <p class="text-xs font-semibold text-stone-300">
                {{ grupo.nombre }} ({{ (opcionesComboSel[grupo.id] ?? []).length }}/{{ grupo.cantidad_requerida }})
              </p>
              <span v-if="grupo.cantidad_requerida > 1" class="text-[11px] text-amber-300/80">
                Puedes repetir sabores
              </span>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="op in grupo.opciones"
                :key="op.producto_id"
                type="button"
                :disabled="op.agotado_hoy"
                class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs transition"
                :class="op.agotado_hoy
                  ? 'border-red-900/60 bg-stone-950/70 text-stone-500 line-through cursor-not-allowed opacity-60'
                  : conteoOpcionGrupo(grupo.id, op.producto_id) > 0
                    ? 'border-birria-ambar bg-birria-guinda text-amber-100 cursor-pointer'
                    : 'border-stone-700 bg-stone-950 text-stone-300 cursor-pointer'"
                @click="!op.agotado_hoy && toggleOpcionGrupo(grupo.id, op.producto_id, grupo.cantidad_requerida)"
              >
                <span>{{ op.nombre }}{{ op.agotado_hoy ? ' (86)' : '' }}</span>
                <span v-if="!op.agotado_hoy && Number(op.precio_extra_mxn) > 0" class="font-semibold text-birria-dorado">
                  +${{ op.precio_extra_mxn }}
                </span>
                <span
                  v-if="conteoOpcionGrupo(grupo.id, op.producto_id) > 1"
                  class="rounded-full bg-amber-400/20 px-1.5 py-0.5 text-[10px] font-bold text-amber-200"
                >
                  ×{{ conteoOpcionGrupo(grupo.id, op.producto_id) }}
                </span>
              </button>
            </div>
          </div>
        </template>

        <p
          v-if="modalConfigError"
          role="alert"
          class="rounded-xl border border-red-700/60 bg-red-950/60 px-3 py-2 text-xs text-red-200"
        >
          {{ modalConfigError }}
        </p>

        <div class="flex justify-end gap-2">
          <button type="button" class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs text-stone-300 cursor-pointer" @click="cerrarModalConfig">
            Cancelar
          </button>
          <button type="button" class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-birria-guinda px-5 text-xs font-bold text-amber-100 cursor-pointer" @click="confirmarConfigProducto">
            <Plus class="h-4 w-4 shrink-0" />
            <span>Agregar</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Cobro Mixto -->
    <div v-if="modalCobro" class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4">
      <div class="max-h-[92dvh] w-full max-w-md overflow-y-auto rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-4">
        <h3 class="text-base font-bold text-stone-100">Cobro de Orden</h3>
        <p class="text-2xl font-extrabold tabular-nums text-birria-dorado">${{ totalTexto }} MXN</p>

        <div class="space-y-2.5">
          <MetodosPago v-model="pagoMetodo1" :metodos="ordenes.catalogos.metodos_pago" etiqueta="Método de pago" />
          <label v-if="pagoMixto" class="block text-xs text-stone-300">
            Monto aplicado
            <input v-model="pagoMonto1" type="number" inputmode="decimal" step="0.01" placeholder="Monto aplicado" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>
          <CobroEfectivo v-if="esEfectivo" v-model="pagoRecibido1" :a-pagar-centavos="pesosACentavos(pagoMonto1)" />
          <input v-if="!esEfectivo || faltaReferencia(ordenes.catalogos.metodos_pago, pagoMetodo1, '')" v-model="pagoRef1" type="text" placeholder="Referencia (si aplica)" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />

          <label class="flex min-h-11 items-center gap-2 text-xs text-stone-300">
            <input v-model="pagoMixto" type="checkbox" class="h-5 w-5" />
            Agregar segundo método de pago (Pago Mixto)
          </label>

          <template v-if="pagoMixto">
            <MetodosPago v-model="pagoMetodo2" :metodos="ordenes.catalogos.metodos_pago" etiqueta="Segundo método de pago" />
            <input :value="pagoMonto2" type="number" readonly aria-label="Monto 2 (saldo restante)" placeholder="Monto 2" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-400" />
            <input v-model="pagoRef2" type="text" placeholder="Referencia pago 2" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </template>
        </div>

        <p v-if="montoInvalido" role="status" class="text-xs text-amber-300">
          Los montos deben sumar el total; el cambio va en "Recibido" (no menor al monto).
        </p>
        <p v-if="avisoCobroIncompleto" role="status" class="text-xs text-amber-300">{{ avisoCobroIncompleto }}</p>

        <input v-if="ordenes.requiereAutorizacion" v-model="ordenes.pinAutorizacion" data-testid="pin-cobro" type="password" inputmode="numeric" autocomplete="off" maxlength="16" placeholder="PIN de supervisor" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />

        <p v-if="ordenes.avisoPrecios" role="status" class="rounded-xl border border-amber-700/60 bg-amber-950/60 px-3 py-2 text-xs text-amber-200">
          {{ ordenes.avisoPrecios }}
        </p>
        <p v-if="ordenes.error" role="alert" data-testid="error-cobro" class="rounded-xl border border-red-700/60 bg-red-950/60 px-3 py-2 text-xs text-red-200">
          {{ ordenes.error }}
        </p>

        <div class="flex justify-end gap-2">
          <button type="button" class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs text-stone-300 cursor-pointer disabled:cursor-not-allowed disabled:opacity-50" :disabled="ordenes.loading" @click="modalCobro = false">
            Cancelar
          </button>
          <button type="button" :disabled="ordenes.loading || montoInvalido || avisoCobroIncompleto !== null" class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-emerald-700 px-5 text-xs font-bold text-white cursor-pointer disabled:cursor-not-allowed disabled:opacity-50" @click="confirmarCobroInmediato">
            <Printer class="h-4 w-4 shrink-0" />
            <span>{{ ordenes.loading ? 'Cobrando…' : 'Cobrar e Imprimir' }}</span>
          </button>
        </div>
      </div>
    </div>
  </section>
</template>
