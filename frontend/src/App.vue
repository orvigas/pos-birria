<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import {
  Bell,
  BellRing,
  Bike,
  BookOpen,
  CircleHelp,
  ClipboardList,
  LogOut,
  Settings,
  Store,
  Wifi,
  WifiOff,
} from '@lucide/vue'
import AdminView from './components/AdminView.vue'
import AssistantDrawer from './components/AssistantDrawer.vue'
import CajaView from './components/CajaView.vue'
import ConfirmarSalida from './components/ConfirmarSalida.vue'
import CatalogoView from './components/CatalogoView.vue'
import LoginView from './components/LoginView.vue'
import OrdenesView from './components/OrdenesView.vue'
import RepartoView from './components/RepartoView.vue'
import {
  evaluateOrderAlerts,
  fetchOrderAlerts,
  isWebPushSupported,
  playNewOrderChime,
  subscribeToWebPush,
  type AlertTrackingState,
  type AlertaOrdenResumen,
} from './services/notifications'
import { loadBusinessConfig, syncBusinessConfig } from './services/businessConfig'
import { useAuthStore } from './stores/auth'
import { useCajaStore } from './stores/caja'
import { useCatalogoStore } from './stores/catalogo'
import { useOrdenesStore } from './stores/ordenes'
import { useSystemStore } from './stores/system'
import { useWhatsappHandoffStore } from './stores/whatsappHandoff'

const system = useSystemStore()
const auth = useAuthStore()
const caja = useCajaStore()
const catalogo = useCatalogoStore()
const ordenes = useOrdenesStore()
const whatsappHandoff = useWhatsappHandoffStore()
const activeTab = ref<'caja' | 'catalogo' | 'ordenes' | 'reparto' | 'admin'>('caja')
const assistantOpen = ref(false)
const confirmandoSalida = ref(false)
const salidaFallida = ref(false)

function pedirSalida(): void {
  salidaFallida.value = false
  confirmandoSalida.value = true
  void ordenes.cargarPendientes().catch(() => undefined)
}

async function confirmarSalida(): Promise<void> {
  const salio = await auth.logout()
  salidaFallida.value = !salio
  confirmandoSalida.value = !salio
}
const negocioNombre = ref(loadBusinessConfig().nombre)

const canSeeCaja = computed(
  () => auth.hasPermission('pos.turno.abrir') || auth.hasPermission('pos.ordenes.crear'),
)
const canSeeCatalogo = computed(
  () => auth.hasPermission('catalogo.ver') || auth.hasPermission('pos.ordenes.crear'),
)
const canSeeOrdenes = computed(
  () => auth.hasPermission('pos.ordenes.crear') || auth.hasPermission('whatsapp.handoff.atender'),
)
const canSeeReparto = computed(() => auth.hasPermission('pos.reparto.ver'))
const canSeeAdmin = computed(
  () =>
    auth.hasPermission('catalogo.gestionar') ||
    auth.hasPermission('seguridad.usuarios.gestionar') ||
    auth.hasPermission('configuracion.gestionar') ||
    auth.hasPermission('inventario.ver') ||
    auth.hasPermission('recetas.gestionar') ||
    auth.hasPermission('finanzas.ver'),
)

function resolveDefaultTab(): void {
  const urlTab =
    typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null
  if (urlTab === 'reparto' && canSeeReparto.value) {
    activeTab.value = 'reparto'
    return
  }
  if (canSeeReparto.value && !canSeeCaja.value && !canSeeCatalogo.value && !canSeeOrdenes.value && !canSeeAdmin.value) {
    activeTab.value = 'reparto'
    return
  }
  if (activeTab.value === 'caja' && !canSeeCaja.value) {
    if (canSeeCatalogo.value) activeTab.value = 'catalogo'
    else if (canSeeOrdenes.value) activeTab.value = 'ordenes'
    else if (canSeeReparto.value) activeTab.value = 'reparto'
    else if (canSeeAdmin.value) activeTab.value = 'admin'
  }
}

const waPendientesCount = ref(0)
const waBannerOrden = ref<AlertaOrdenResumen | null>(null)
const menuActualizadoAviso = ref(false)
const pushSupported = ref(isWebPushSupported())
const pushActive = ref(
  typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted',
)
const pushBusy = ref(false)
const pushFeedback = ref<string | null>(null)

let alertsEtag: string | null = null
let lastCatalogoVersion: number | null = null
let lastCajaVersion: number | null = null
let lastMenuVigenteKey: string | null = null
let lastTurnoHorarioId: number | null = null
let alertTracking: AlertTrackingState = {
  lastWaOrderId: null,
  lastComprobanteId: null,
  lastHandoffsPendientes: null,
  lastHandoffMensajeId: null,
}
let alertsInterval: ReturnType<typeof setInterval> | null = null
let menuAvisoTimeout: ReturnType<typeof setTimeout> | null = null

function notificarMenuActualizado(): void {
  menuActualizadoAviso.value = true
  if (menuAvisoTimeout !== null) clearTimeout(menuAvisoTimeout)
  menuAvisoTimeout = setTimeout(() => {
    menuActualizadoAviso.value = false
  }, 4500)
}

async function pollWhatsappAlerts(): Promise<void> {
  if (
    !auth.isAuthenticated ||
    !auth.token ||
    !system.isOnline ||
    (!auth.hasPermission('pos.ordenes.crear') && !auth.hasPermission('whatsapp.handoff.atender'))
  ) {
    return
  }

  try {
    const res = await fetchOrderAlerts(auth.token, auth.terminal?.id ?? null, alertsEtag)
    if (res.etag) {
      alertsEtag = res.etag
    }
    if (res.notModified || !res.data) {
      return
    }

    const payload = res.data.data
    const nextCatalogoVersion = typeof payload.catalogo_version === 'number' ? payload.catalogo_version : null
    const nextCajaVersion = typeof payload.caja_version === 'number' ? payload.caja_version : null
    const nextMenuKey = Array.isArray(payload.menu_vigente_ids) ? payload.menu_vigente_ids.join(',') : null
    const nextTurnoHorarioId = payload.turno_horario_id ?? null

    const cambioCatalogo =
      (lastCatalogoVersion !== null && nextCatalogoVersion !== null && nextCatalogoVersion !== lastCatalogoVersion) ||
      (lastMenuVigenteKey !== null && nextMenuKey !== null && nextMenuKey !== lastMenuVigenteKey)
    const cambioTurnoHorario = lastTurnoHorarioId !== null && nextTurnoHorarioId !== lastTurnoHorarioId
    const cambioCaja = lastCajaVersion !== null && nextCajaVersion !== null && nextCajaVersion !== lastCajaVersion

    if (nextCatalogoVersion !== null) lastCatalogoVersion = nextCatalogoVersion
    if (nextCajaVersion !== null) lastCajaVersion = nextCajaVersion
    if (nextMenuKey !== null) lastMenuVigenteKey = nextMenuKey
    lastTurnoHorarioId = nextTurnoHorarioId

    if (cambioCatalogo || cambioTurnoHorario || cambioCaja) {
      const tareas: Array<Promise<unknown>> = []
      if (cambioCatalogo) {
        tareas.push(catalogo.sincronizarCatalogo())
      }
      if ((cambioTurnoHorario || cambioCaja) && canSeeCaja.value) {
        tareas.push(
          caja.cargarTurnoActivo().then(() => {
            if (cambioCaja && activeTab.value === 'caja' && caja.turnoActivo) {
              return caja.cargarMovimientos(caja.turnoActivo.id)
            }
          }),
        )
      }
      void Promise.all(tareas).then(() => {
        if (cambioCatalogo || cambioTurnoHorario) {
          notificarMenuActualizado()
        }
      })
    }

    waPendientesCount.value = payload.pendientes_whatsapp + (payload.handoffs_pendientes ?? 0)
    whatsappHandoff.sincronizarResumenAlertas(
      payload.handoffs_pendientes ?? 0,
      payload.handoffs_urgentes ?? 0,
    )

    const newest = payload.ultimas[0] ?? null
    const evalResult = evaluateOrderAlerts(alertTracking, payload)

    if (evalResult.shouldChime) {
      if (evalResult.isNewOrderOrReceipt && newest) {
        waBannerOrden.value = newest
      }
      playNewOrderChime()
    } else if (newest && alertTracking.lastWaOrderId === null && payload.pendientes_whatsapp > 0) {
      waBannerOrden.value = newest
    } else if (payload.pendientes_whatsapp === 0) {
      waBannerOrden.value = null
    }

    alertTracking = evalResult.nextState
  } catch {
    // Polling silencioso; el indicador de red y siguientes ciclos recuperan automáticamente.
  }
}

function startAlertsPolling(): void {
  stopAlertsPolling()
  if (!auth.isAuthenticated) return
  void pollWhatsappAlerts()
  alertsInterval = setInterval(() => {
    void pollWhatsappAlerts()
  }, 8000)
}

function stopAlertsPolling(): void {
  if (alertsInterval !== null) {
    clearInterval(alertsInterval)
    alertsInterval = null
  }
}

async function activarAlertasPush(): Promise<void> {
  if (!auth.token || pushBusy.value) return
  pushBusy.value = true
  pushFeedback.value = null
  try {
    const result = await subscribeToWebPush(auth.token, auth.terminal?.id ?? null)
    pushActive.value = result.ok
    pushFeedback.value = result.message
    if (result.ok) {
      playNewOrderChime()
    }
    setTimeout(() => {
      pushFeedback.value = null
    }, 5000)
  } finally {
    pushBusy.value = false
  }
}

function irAOrdenesDesdeBanner(): void {
  activeTab.value = 'ordenes'
  waBannerOrden.value = null
}

function onOnline(): void {
  system.syncOnlineState()
  if (auth.isAuthenticated) {
    void ordenes.sincronizarAutomatico()
    void pollWhatsappAlerts()
    if (caja.turnoSinVerificar) void caja.cargarTurnoActivo()
  }
}

watch(
  () => auth.isAuthenticated,
  (authenticated) => {
    if (authenticated) {
      resolveDefaultTab()
      alertsEtag = null
      lastCatalogoVersion = null
      lastCajaVersion = null
      lastMenuVigenteKey = null
      lastTurnoHorarioId = null
      alertTracking = {
        lastWaOrderId: null,
        lastComprobanteId: null,
        lastHandoffsPendientes: null,
        lastHandoffMensajeId: null,
      }
      if (canSeeCaja.value) {
        void caja.cargarTurnoActivo()
      }
      startAlertsPolling()
      void ordenes.sincronizarAutomatico()
    } else {
      stopAlertsPolling()
      waPendientesCount.value = 0
      waBannerOrden.value = null
      whatsappHandoff.sincronizarResumenAlertas(0, 0)
    }
  },
)

onMounted(() => {
  auth.hydrateFromStorage()
  if (auth.isAuthenticated) {
    resolveDefaultTab()
  }
  window.addEventListener('online', onOnline)
  window.addEventListener('offline', system.syncOnlineState)
  void system.checkHealth()
  void syncBusinessConfig().then((cfg) => {
    negocioNombre.value = cfg.nombre
  })
  if (auth.isAuthenticated) {
    void ordenes.restaurarBorrador()
    void ordenes.sincronizarAutomatico()
    if (canSeeCaja.value && !caja.turnoActivo) {
      void caja.cargarTurnoActivo()
    }
    startAlertsPolling()
  }
})

onUnmounted(() => {
  stopAlertsPolling()
  if (menuAvisoTimeout !== null) {
    clearTimeout(menuAvisoTimeout)
    menuAvisoTimeout = null
  }
  window.removeEventListener('online', onOnline)
  window.removeEventListener('offline', system.syncOnlineState)
})
</script>

<template>
  <div
    class="relative min-h-screen text-stone-100"
    :class="!auth.isAuthenticated ? 'overflow-hidden' : 'bg-gradient-to-b from-birria-guinda-dark via-stone-950 to-stone-950'"
    :style="!auth.isAuthenticated ? 'background: radial-gradient(circle at 50% 35%, #7c1414 0%, #490808 55%, #1a0505 100%)' : undefined"
  >
    <div
      v-if="!auth.isAuthenticated"
      aria-hidden="true"
      class="pointer-events-none fixed inset-0 bg-repeat opacity-15"
      style="background-image: url('/fondo-birria.webp'); background-size: 240px auto"
    />
    <header class="relative z-10 border-b border-birria-ambar/20 bg-stone-950/80 px-4 py-3 backdrop-blur">
      <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2.5 sm:gap-3">
        <div class="flex items-center gap-2.5">
          <img
            src="/logo-birria.webp"
            alt="Birriería El Muñeco"
            class="h-10 w-auto shrink-0 object-contain"
          />
          <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-birria-dorado">
              {{ negocioNombre }}
            </p>
            <p class="text-sm font-bold text-stone-100">POS PWA Offline-First</p>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 sm:gap-3">
          <nav v-if="auth.isAuthenticated" class="flex flex-wrap items-center gap-1.5">
            <button
              v-if="canSeeCaja"
              type="button"
              data-tour="nav-caja"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border px-2.5 text-xs font-bold cursor-pointer sm:px-3.5"
              :class="activeTab === 'caja' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'caja'"
            >
              <Store class="h-4 w-4 shrink-0" />
              <span>Caja</span>
            </button>
            <button
              v-if="canSeeCatalogo"
              type="button"
              data-tour="nav-catalogo"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border px-2.5 text-xs font-bold cursor-pointer sm:px-3.5"
              :class="activeTab === 'catalogo' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'catalogo'"
            >
              <BookOpen class="h-4 w-4 shrink-0" />
              <span>Catálogo</span>
            </button>
            <button
              v-if="canSeeOrdenes"
              type="button"
              data-tour="nav-ordenes"
              class="relative inline-flex min-h-11 items-center gap-1.5 rounded-xl border px-2.5 text-xs font-bold cursor-pointer sm:px-3.5"
              :class="activeTab === 'ordenes' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'ordenes'"
            >
              <ClipboardList class="h-4 w-4 shrink-0" />
              <span>Órdenes{{ ordenes.pendientesCount > 0 ? ` (${ordenes.pendientesCount})` : '' }}</span>
              <span
                v-if="waPendientesCount > 0"
                class="ml-0.5 inline-flex items-center justify-center rounded-full bg-emerald-500 px-1.5 py-0.5 text-[10px] font-extrabold text-stone-950 animate-pulse"
                title="Pedidos pendientes de WhatsApp"
              >
                WA {{ waPendientesCount }}
              </span>
            </button>
            <button
              v-if="canSeeReparto"
              type="button"
              data-tour="nav-reparto"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border px-2.5 text-xs font-bold cursor-pointer sm:px-3.5"
              :class="activeTab === 'reparto' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'reparto'"
            >
              <Bike class="h-4 w-4 shrink-0" />
              <span>Reparto</span>
            </button>
            <button
              v-if="canSeeAdmin"
              type="button"
              data-tour="nav-admin"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border px-2.5 text-xs font-bold cursor-pointer sm:px-3.5"
              :class="activeTab === 'admin' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'admin'"
            >
              <Settings class="h-4 w-4 shrink-0" />
              <span>Admin</span>
            </button>
          </nav>

          <span
            data-tour="status-red"
            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold"
            :class="system.isOnline ? 'border border-emerald-700/50 bg-emerald-950 text-emerald-300' : 'border border-amber-700/50 bg-amber-950 text-amber-300'"
          >
            <Wifi v-if="system.isOnline" class="h-3.5 w-3.5 shrink-0" />
            <WifiOff v-else class="h-3.5 w-3.5 shrink-0" />
            {{ system.isOnline ? 'En línea' : 'Offline' }}
          </span>

          <template v-if="auth.isAuthenticated">
            <button
              v-if="pushSupported"
              type="button"
              data-tour="btn-alertas"
              :disabled="pushBusy"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border px-3 text-xs font-semibold cursor-pointer"
              :class="pushActive ? 'border-emerald-700/60 bg-emerald-950/80 text-emerald-300' : 'border-amber-600/60 bg-amber-950/60 text-amber-200 hover:bg-amber-900/60'"
              :title="pushActive ? 'Notificaciones Push activas' : 'Activar alertas Web Push para pedidos WhatsApp'"
              @click="activarAlertasPush"
            >
              <BellRing v-if="pushActive" class="h-4 w-4 shrink-0" />
              <Bell v-else class="h-4 w-4 shrink-0" />
              <span>{{ pushActive ? 'Activas' : 'Alertas' }}</span>
            </button>
            <span class="hidden text-xs text-stone-300 md:inline">
              {{ auth.usuario?.nombre }} · {{ auth.terminal?.codigo }}
            </span>
            <button
              type="button"
              :disabled="auth.loading"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-900 px-3.5 text-xs font-semibold text-stone-200 hover:bg-stone-800 cursor-pointer"
              @click="pedirSalida"
            >
              <LogOut class="h-4 w-4 shrink-0" />
              <span>Salir</span>
            </button>
          </template>
        </div>
      </div>
    </header>

    <ConfirmarSalida
      v-if="confirmandoSalida && auth.isAuthenticated"
      :pendientes="ordenes.pendientesCount"
      :offline="!system.isOnline"
      :fallo="salidaFallida"
      @confirmar="confirmarSalida"
      @cancelar="confirmandoSalida = false"
    />

    <p
      v-if="system.actualizacionPendiente"
      role="status"
      class="border-b border-amber-500/40 bg-amber-950/80 px-4 py-2 text-center text-xs font-semibold text-amber-100"
    >
      Hay una versión nueva. Se instalará sola al terminar la venta.
    </p>

    <div
      v-if="pushFeedback"
      class="mx-auto mt-3 max-w-5xl px-4"
    >
      <div class="rounded-xl border border-birria-ambar/40 bg-stone-900/90 px-4 py-2 text-xs text-amber-200">
        {{ pushFeedback }}
      </div>
    </div>

    <div
      v-if="auth.isAuthenticated && menuActualizadoAviso"
      role="status"
      class="mx-auto mt-3 max-w-5xl px-4"
    >
      <div class="rounded-xl border border-emerald-600/50 bg-emerald-950/80 px-4 py-2 text-xs font-semibold text-emerald-200">
        Menú actualizado con el horario vigente.
      </div>
    </div>

    <div
      v-if="auth.isAuthenticated && waBannerOrden"
      class="mx-auto mt-3 max-w-5xl px-4"
    >
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-500/50 bg-emerald-950/90 px-4 py-3 text-sm text-emerald-100 shadow-lg">
        <div>
          <p class="inline-flex items-center gap-1.5 font-bold text-emerald-300">
            <BellRing class="h-4 w-4 shrink-0" />
            <span>Nuevo pedido de WhatsApp ({{ waPendientesCount }} pendiente{{ waPendientesCount === 1 ? '' : 's' }})</span>
          </p>
          <p class="text-xs text-emerald-100/90">
            {{ waBannerOrden.folio }} · {{ waBannerOrden.referencia_cliente || 'Cliente WhatsApp' }} · ${{ waBannerOrden.total_mxn }} MXN
          </p>
        </div>
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="min-h-10 rounded-xl bg-emerald-500 px-3.5 text-xs font-bold text-stone-950 hover:bg-emerald-400 cursor-pointer"
            @click="irAOrdenesDesdeBanner"
          >
            Ver órdenes
          </button>
          <button
            type="button"
            class="min-h-10 rounded-xl border border-emerald-700 px-3 text-xs font-semibold text-emerald-200 hover:bg-emerald-900/60 cursor-pointer"
            @click="waBannerOrden = null"
          >
            Ocultar
          </button>
        </div>
      </div>
    </div>

    <main class="relative mx-auto flex max-w-5xl flex-col items-center justify-center p-4 sm:p-6">
      <LoginView v-if="!auth.isAuthenticated" />
      <CajaView v-else-if="activeTab === 'caja'" />
      <CatalogoView v-else-if="activeTab === 'catalogo'" />
      <OrdenesView v-else-if="activeTab === 'ordenes'" />
      <RepartoView v-else-if="activeTab === 'reparto'" />
      <AdminView v-else />
    </main>

    <button
      v-if="auth.isAuthenticated"
      type="button"
      class="fixed z-30 inline-flex min-h-12 items-center gap-1.5 rounded-full border border-birria-ambar/70 bg-birria-guinda px-4 text-xs font-bold text-amber-100 shadow-lg hover:bg-birria-guinda-light cursor-pointer"
      :class="activeTab === 'catalogo' ? 'bottom-24 right-4 lg:bottom-4 lg:left-4 lg:right-auto' : 'bottom-4 right-4'"
      aria-label="Abrir ayuda interactiva"
      @click="assistantOpen = true"
    >
      <CircleHelp class="h-4 w-4 shrink-0" />
      <span>Ayuda</span>
    </button>

    <AssistantDrawer
      :open="assistantOpen"
      :active-tab="activeTab"
      :roles="auth.usuario?.roles ?? []"
      @close="assistantOpen = false"
    />
  </div>
</template>
