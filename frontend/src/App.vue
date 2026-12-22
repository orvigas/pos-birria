<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import AdminView from './components/AdminView.vue'
import AssistantDrawer from './components/AssistantDrawer.vue'
import CajaView from './components/CajaView.vue'
import CatalogoView from './components/CatalogoView.vue'
import LoginView from './components/LoginView.vue'
import OrdenesView from './components/OrdenesView.vue'
import {
  fetchOrderAlerts,
  isWebPushSupported,
  playNewOrderChime,
  subscribeToWebPush,
  type AlertaOrdenResumen,
} from './services/notifications'
import { loadBusinessConfig, syncBusinessConfig } from './services/businessConfig'
import { useAuthStore } from './stores/auth'
import { useOrdenesStore } from './stores/ordenes'
import { useSystemStore } from './stores/system'

const system = useSystemStore()
const auth = useAuthStore()
const ordenes = useOrdenesStore()
const activeTab = ref<'caja' | 'catalogo' | 'ordenes' | 'admin'>('caja')
const assistantOpen = ref(false)
const negocioNombre = ref(loadBusinessConfig().nombre)

const waPendientesCount = ref(0)
const waBannerOrden = ref<AlertaOrdenResumen | null>(null)
const pushSupported = ref(isWebPushSupported())
const pushActive = ref(
  typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted',
)
const pushBusy = ref(false)
const pushFeedback = ref<string | null>(null)

let alertsEtag: string | null = null
let lastSeenWaOrderId: number | null = null
let lastSeenComprobanteId: number | null = null
let alertsInterval: ReturnType<typeof setInterval> | null = null

async function pollWhatsappAlerts(): Promise<void> {
  if (!auth.isAuthenticated || !auth.token || !system.isOnline) {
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
    waPendientesCount.value = payload.pendientes_whatsapp
    const newest = payload.ultimas[0] ?? null
    const ultimoCompId = payload.ultimo_comprobante_id ?? 0

    const isNewOrder = newest !== null && lastSeenWaOrderId !== null && newest.id > lastSeenWaOrderId
    const isNewReceipt = lastSeenComprobanteId !== null && ultimoCompId > lastSeenComprobanteId

    if (isNewOrder || isNewReceipt) {
      if (newest) waBannerOrden.value = newest
      playNewOrderChime()
    } else if (newest && lastSeenWaOrderId === null && payload.pendientes_whatsapp > 0) {
      waBannerOrden.value = newest
    } else if (payload.pendientes_whatsapp === 0) {
      waBannerOrden.value = null
    }

    lastSeenWaOrderId = newest ? newest.id : 0
    lastSeenComprobanteId = ultimoCompId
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
    void ordenes.sincronizarPendientes()
    void pollWhatsappAlerts()
  }
}

watch(
  () => auth.isAuthenticated,
  (authenticated) => {
    if (authenticated) {
      alertsEtag = null
      lastSeenWaOrderId = null
      startAlertsPolling()
    } else {
      stopAlertsPolling()
      waPendientesCount.value = 0
      waBannerOrden.value = null
    }
  },
)

onMounted(() => {
  auth.hydrateFromStorage()
  window.addEventListener('online', onOnline)
  window.addEventListener('offline', system.syncOnlineState)
  void system.checkHealth()
  void syncBusinessConfig().then((cfg) => {
    negocioNombre.value = cfg.nombre
  })
  if (auth.isAuthenticated) {
    startAlertsPolling()
  }
})

onUnmounted(() => {
  stopAlertsPolling()
  window.removeEventListener('online', onOnline)
  window.removeEventListener('offline', system.syncOnlineState)
})
</script>

<template>
  <div class="min-h-screen bg-gradient-to-b from-birria-guinda-dark via-stone-950 to-stone-950 text-stone-100">
    <header class="border-b border-birria-ambar/20 bg-stone-950/80 px-4 py-3 backdrop-blur">
      <div class="mx-auto flex max-w-5xl items-center justify-between gap-3">
        <div>
          <p class="text-xs font-semibold uppercase tracking-widest text-birria-dorado">
            {{ negocioNombre }}
          </p>
          <p class="text-sm font-bold text-stone-100">POS PWA Offline-First</p>
        </div>

        <div class="flex items-center gap-2 sm:gap-3">
          <nav v-if="auth.isAuthenticated" class="flex items-center gap-1.5">
            <button
              type="button"
              data-tour="nav-caja"
              class="min-h-11 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
              :class="activeTab === 'caja' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'caja'"
            >
              Caja
            </button>
            <button
              type="button"
              data-tour="nav-catalogo"
              class="min-h-11 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
              :class="activeTab === 'catalogo' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'catalogo'"
            >
              Catálogo
            </button>
            <button
              type="button"
              data-tour="nav-ordenes"
              class="relative min-h-11 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
              :class="activeTab === 'ordenes' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'ordenes'"
            >
              Órdenes{{ ordenes.pendientesCount > 0 ? ` (${ordenes.pendientesCount})` : '' }}
              <span
                v-if="waPendientesCount > 0"
                class="ml-1.5 inline-flex items-center justify-center rounded-full bg-emerald-500 px-1.5 py-0.5 text-[10px] font-extrabold text-stone-950 animate-pulse"
                title="Pedidos pendientes de WhatsApp"
              >
                WA {{ waPendientesCount }}
              </span>
            </button>
            <button
              v-if="
                auth.hasPermission('catalogo.gestionar') ||
                auth.hasPermission('seguridad.usuarios.gestionar') ||
                auth.hasPermission('configuracion.gestionar') ||
                auth.hasPermission('inventario.ver') ||
                auth.hasPermission('recetas.gestionar') ||
                auth.hasPermission('finanzas.ver')
              "
              type="button"
              data-tour="nav-admin"
              class="min-h-11 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
              :class="activeTab === 'admin' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'admin'"
            >
              Admin
            </button>
          </nav>

          <span
            data-tour="status-red"
            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold"
            :class="system.isOnline ? 'border border-emerald-700/50 bg-emerald-950 text-emerald-300' : 'border border-amber-700/50 bg-amber-950 text-amber-300'"
          >
            <span class="h-2 w-2 rounded-full" :class="system.isOnline ? 'bg-emerald-400' : 'bg-amber-400'" />
            {{ system.isOnline ? 'En línea' : 'Offline' }}
          </span>

          <template v-if="auth.isAuthenticated">
            <button
              v-if="pushSupported"
              type="button"
              data-tour="btn-alertas"
              :disabled="pushBusy"
              class="min-h-11 rounded-xl border px-3 text-xs font-semibold cursor-pointer"
              :class="pushActive ? 'border-emerald-700/60 bg-emerald-950/80 text-emerald-300' : 'border-amber-600/60 bg-amber-950/60 text-amber-200 hover:bg-amber-900/60'"
              :title="pushActive ? 'Notificaciones Push activas' : 'Activar alertas Web Push para pedidos WhatsApp'"
              @click="activarAlertasPush"
            >
              {{ pushActive ? '🔔 Activas' : '🔔 Alertas' }}
            </button>
            <span class="hidden text-xs text-stone-300 md:inline">
              {{ auth.usuario?.nombre }} · {{ auth.terminal?.codigo }}
            </span>
            <button
              type="button"
              :disabled="auth.loading"
              class="min-h-11 rounded-xl border border-stone-700 bg-stone-900 px-3.5 text-xs font-semibold text-stone-200 hover:bg-stone-800 cursor-pointer"
              @click="auth.logout"
            >
              Salir
            </button>
          </template>
        </div>
      </div>
    </header>

    <div
      v-if="pushFeedback"
      class="mx-auto mt-3 max-w-5xl px-4"
    >
      <div class="rounded-xl border border-birria-ambar/40 bg-stone-900/90 px-4 py-2 text-xs text-amber-200">
        {{ pushFeedback }}
      </div>
    </div>

    <div
      v-if="auth.isAuthenticated && waBannerOrden"
      class="mx-auto mt-3 max-w-5xl px-4"
    >
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-500/50 bg-emerald-950/90 px-4 py-3 text-sm text-emerald-100 shadow-lg">
        <div>
          <p class="font-bold text-emerald-300">
            🔔 Nuevo pedido de WhatsApp ({{ waPendientesCount }} pendiente{{ waPendientesCount === 1 ? '' : 's' }})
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

    <main class="mx-auto flex max-w-5xl flex-col items-center justify-center p-4 sm:p-6">
      <LoginView v-if="!auth.isAuthenticated" />
      <CajaView v-else-if="activeTab === 'caja'" />
      <CatalogoView v-else-if="activeTab === 'catalogo'" />
      <OrdenesView v-else-if="activeTab === 'ordenes'" />
      <AdminView v-else />
    </main>

    <button
      v-if="auth.isAuthenticated"
      type="button"
      class="fixed bottom-4 right-4 z-40 inline-flex min-h-12 items-center gap-1.5 rounded-full border border-birria-ambar/70 bg-birria-guinda px-4 text-xs font-bold text-amber-100 shadow-lg hover:bg-birria-guinda-light cursor-pointer"
      aria-label="Abrir ayuda interactiva"
      @click="assistantOpen = true"
    >
      ? Ayuda
    </button>

    <AssistantDrawer
      :open="assistantOpen"
      :active-tab="activeTab"
      :roles="auth.usuario?.roles ?? []"
      @close="assistantOpen = false"
    />
  </div>
</template>
