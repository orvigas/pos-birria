<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import {
  Bike,
  CheckCircle2,
  Clock,
  Copy,
  ExternalLink,
  MapPin,
  MessageCircle,
  Navigation,
  Package,
  Phone,
  Radio,
  RefreshCw,
  UserCheck,
  X,
} from '@lucide/vue'
import { API_BASE_URL } from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useRepartoStore, type EstadoRepartidor, type RepartoOrden } from '../stores/reparto'

const auth = useAuthStore()
const reparto = useRepartoStore()

let pollInterval: ReturnType<typeof setInterval> | null = null
let geoWatchId: number | null = null
let lastGpsSentAt = 0
let wakeLockSentinel: WakeLockSentinel | null = null

const gpsActivo = ref(false)
const showTraccarModal = ref(false)
const copiadoTraccar = ref(false)

const puedeActualizar = computed(() => auth.hasPermission('pos.reparto.actualizar') || auth.hasPermission('pos.ordenes.crear'))

const pendientesCount = computed(
  () => reparto.ordenes.filter((o) => o.estado_operativo === 'lista' || o.estado_operativo === 'en_reparto').length,
)

const estaEnRuta = computed(
  () =>
    reparto.miEstado?.estado === 'EN_RUTA' ||
    reparto.ordenes.some((o) => o.estado_operativo === 'en_reparto' && o.reparto?.repartidor_id === auth.usuario?.id),
)

const osmandEndpointUrl = computed(() => {
  if (reparto.trackingTokenInfo?.osmand_url) return reparto.trackingTokenInfo.osmand_url
  const base = API_BASE_URL.startsWith('http')
    ? API_BASE_URL.replace(/\/+$/, '')
    : `${window.location.origin}${API_BASE_URL.replace(/\/+$/, '')}`
  return `${base}/reparto/osmand`
})

function buildMapsUrl(orden: RepartoOrden): string | null {
  if (orden.maps_url) return orden.maps_url
  if (orden.direccion_entrega) {
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(orden.direccion_entrega)}`
  }
  return null
}

function cleanPhone(tel: string | null): string {
  if (!tel) return ''
  return tel.replace(/\D/g, '')
}

function tomadoPorOtro(orden: RepartoOrden): boolean {
  if (!orden.reparto || !auth.usuario || orden.reparto.repartidor_id === null) return false
  return orden.reparto.repartidor_id !== auth.usuario.id
}

function estadoLabel(estado: RepartoOrden['estado_operativo']): string {
  switch (estado) {
    case 'lista':
      return 'Listo para salir'
    case 'en_reparto':
      return 'En reparto'
    case 'en_cocina':
      return 'En cocina'
    case 'entregada':
      return 'Entregado'
  }
}

function estadoClass(estado: RepartoOrden['estado_operativo']): string {
  switch (estado) {
    case 'lista':
      return 'border-amber-500/40 bg-amber-950/60 text-amber-200'
    case 'en_reparto':
      return 'border-sky-500/40 bg-sky-950/60 text-sky-200'
    case 'en_cocina':
      return 'border-stone-700 bg-stone-800/80 text-stone-300'
    case 'entregada':
      return 'border-emerald-500/40 bg-emerald-950/60 text-emerald-200'
  }
}

function badgeMiEstadoClass(estado?: EstadoRepartidor): string {
  switch (estado) {
    case 'EN_RUTA':
      return 'border-sky-500/50 bg-sky-950/70 text-sky-200'
    case 'EN_PAUSA':
      return 'border-amber-500/50 bg-amber-950/70 text-amber-200'
    case 'FUERA_TURNO':
      return 'border-stone-700 bg-stone-800 text-stone-300'
    default:
      return 'border-emerald-500/50 bg-emerald-950/70 text-emerald-200'
  }
}

function miEstadoTexto(estado?: EstadoRepartidor): string {
  switch (estado) {
    case 'EN_RUTA':
      return 'En ruta'
    case 'EN_PAUSA':
      return 'En pausa'
    case 'FUERA_TURNO':
      return 'Fuera de turno'
    default:
      return 'Disponible'
  }
}

async function adquirirWakeLock(): Promise<void> {
  if (typeof navigator === 'undefined' || !('wakeLock' in navigator)) return
  try {
    wakeLockSentinel = await navigator.wakeLock.request('screen')
  } catch {
    // WakeLock puede fallar si la pestaña no está visible o batería baja
  }
}

function liberarWakeLock(): void {
  if (wakeLockSentinel) {
    void wakeLockSentinel.release().catch(() => {})
    wakeLockSentinel = null
  }
}

function iniciarTrackingGps(): void {
  if (typeof navigator === 'undefined' || !('geolocation' in navigator) || geoWatchId !== null) return
  gpsActivo.value = true
  void adquirirWakeLock()
  geoWatchId = navigator.geolocation.watchPosition(
    (pos) => {
      const now = Date.now()
      if (now - lastGpsSentAt < 12000) return
      lastGpsSentAt = now
      void reparto.enviarUbicacion(
        pos.coords.latitude,
        pos.coords.longitude,
        pos.coords.accuracy ?? null,
        pos.coords.speed ?? null,
      )
    },
    () => {
      // Silencioso si el usuario deniega permisos o pierde señal temporalmente
    },
    { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 },
  )
}

function detenerTrackingGps(): void {
  if (geoWatchId !== null && typeof navigator !== 'undefined' && 'geolocation' in navigator) {
    navigator.geolocation.clearWatch(geoWatchId)
    geoWatchId = null
  }
  gpsActivo.value = false
  liberarWakeLock()
}

function handleVisibilityChange(): void {
  if (typeof document === 'undefined') return
  if (document.visibilityState === 'visible' && estaEnRuta.value) {
    void adquirirWakeLock()
    void reparto.cargarOrdenes()
  }
}

async function copiarTexto(texto: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(texto)
    copiadoTraccar.value = true
    setTimeout(() => {
      copiadoTraccar.value = false
    }, 2000)
  } catch {
    // Ignorar si clipboard no está disponible
  }
}

watch(
  estaEnRuta,
  (activo) => {
    if (activo) {
      iniciarTrackingGps()
    } else {
      detenerTrackingGps()
    }
  },
  { immediate: true },
)

onMounted(() => {
  void reparto.cargarMiEstado()
  void reparto.cargarOrdenes()
  if (typeof document !== 'undefined') {
    document.addEventListener('visibilitychange', handleVisibilityChange)
  }
  pollInterval = setInterval(() => {
    void reparto.cargarOrdenes()
    void reparto.cargarMiEstado()
  }, 15000)
})

onUnmounted(() => {
  detenerTrackingGps()
  if (typeof document !== 'undefined') {
    document.removeEventListener('visibilitychange', handleVisibilityChange)
  }
  if (pollInterval !== null) {
    clearInterval(pollInterval)
    pollInterval = null
  }
})
</script>

<template>
  <section class="w-full max-w-3xl space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <div class="flex items-center gap-2.5">
        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-birria-guinda/80 text-amber-200">
          <Bike class="h-5 w-5" />
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-bold text-stone-100">
              Entregas a Domicilio
              <span v-if="pendientesCount > 0" class="ml-1.5 rounded-full bg-amber-400 px-2 py-0.5 text-xs font-extrabold text-stone-950">
                {{ pendientesCount }}
              </span>
            </h2>
            <span
              class="rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
              :class="badgeMiEstadoClass(reparto.miEstado?.estado)"
            >
              {{ miEstadoTexto(reparto.miEstado?.estado) }}
            </span>
          </div>
          <p class="text-xs text-stone-400">Pedidos pagados listos o en ruta para entrega.</p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          v-if="puedeActualizar"
          type="button"
          class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs font-bold text-stone-200 hover:border-birria-ambar cursor-pointer"
          @click="showTraccarModal = true"
        >
          <Radio class="h-4 w-4 text-sky-400" :class="gpsActivo ? 'animate-pulse' : ''" />
          <span>GPS / Traccar</span>
        </button>

        <button
          type="button"
          :disabled="reparto.loading"
          class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-950 px-3.5 text-xs font-bold text-stone-200 hover:border-birria-ambar cursor-pointer disabled:opacity-50"
          @click="reparto.cargarOrdenes()"
        >
          <RefreshCw class="h-4 w-4" :class="reparto.loading ? 'animate-spin' : ''" />
          <span>Actualizar</span>
        </button>
      </div>
    </div>

    <!-- Selector de estado del repartidor -->
    <div v-if="puedeActualizar" class="rounded-2xl border border-stone-800 bg-stone-900/90 p-3 space-y-2">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-bold text-stone-300">Mi disponibilidad en turno:</span>
        <div class="flex flex-wrap gap-1.5">
          <button
            v-for="opt in [
              { id: 'DISPONIBLE', label: 'Disponible' },
              { id: 'EN_PAUSA', label: 'En pausa' },
              { id: 'FUERA_TURNO', label: 'Fuera de turno' },
            ] as const"
            :key="opt.id"
            type="button"
            :disabled="estaEnRuta"
            class="min-h-9 rounded-lg border px-3 text-xs font-bold cursor-pointer transition disabled:opacity-40 disabled:cursor-not-allowed"
            :class="
              reparto.miEstado?.estado === opt.id
                ? 'border-birria-dorado bg-birria-guinda text-amber-100'
                : 'border-stone-700 bg-stone-950 text-stone-300 hover:border-stone-500'
            "
            @click="reparto.cambiarMiEstado(opt.id)"
          >
            {{ opt.label }}
          </button>
        </div>
      </div>

      <p v-if="estaEnRuta" class="rounded-lg border border-sky-500/30 bg-sky-950/50 px-3 py-1.5 text-[11px] font-medium text-sky-200">
        Estás <strong>En ruta</strong> con un pedido activo (GPS activo en primer plano). Al marcarlo como entregado volverás a Disponible automáticamente.
      </p>
    </div>

    <p v-if="reparto.error" class="rounded-xl border border-red-500/40 bg-red-950/60 px-4 py-3 text-xs font-semibold text-red-200">
      {{ reparto.error }}
    </p>

    <div v-if="!reparto.loading && reparto.ordenes.length === 0" class="rounded-2xl border border-stone-800 bg-stone-900/70 p-8 text-center">
      <Bike class="mx-auto mb-2 h-8 w-8 text-stone-500" />
      <p class="text-sm font-semibold text-stone-300">No hay entregas a domicilio activas por el momento.</p>
      <p class="mt-1 text-xs text-stone-500">Cuando cocina marque un pedido como listo, aparecerá aquí automáticamente.</p>
    </div>

    <div class="space-y-3">
      <article
        v-for="orden in reparto.ordenes"
        :key="orden.id"
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3 shadow-lg"
      >
        <!-- Encabezado: Folio, Estado y Pagado -->
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <span class="text-base font-extrabold tracking-tight text-birria-dorado">{{ orden.folio }}</span>
            <span class="rounded-lg border px-2 py-0.5 text-[11px] font-bold" :class="estadoClass(orden.estado_operativo)">
              {{ estadoLabel(orden.estado_operativo) }}
            </span>
            <span
              v-if="orden.reparto?.eta_min_minutos && orden.reparto?.eta_max_minutos"
              class="rounded-lg border border-indigo-500/40 bg-indigo-950/60 px-2 py-0.5 text-[11px] font-bold text-indigo-200"
            >
              ETA {{ orden.reparto.eta_min_minutos }}–{{ orden.reparto.eta_max_minutos }} min
            </span>
          </div>
          <span class="inline-flex items-center gap-1 rounded-lg border border-emerald-500/30 bg-emerald-950/60 px-2.5 py-1 text-[11px] font-bold text-emerald-200">
            <CheckCircle2 class="h-3.5 w-3.5" />
            <span>Pagado</span>
          </span>
        </div>

        <!-- Cliente y Contacto -->
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-stone-800 bg-stone-950/80 p-3">
          <div>
            <p class="text-sm font-bold text-stone-100">{{ orden.cliente }}</p>
            <p v-if="orden.telefono" class="text-xs text-stone-400">{{ orden.telefono }}</p>
          </div>
          <div v-if="cleanPhone(orden.telefono)" class="flex items-center gap-2">
            <a
              :href="`tel:+${cleanPhone(orden.telefono)}`"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-900 px-3 text-xs font-bold text-stone-100 hover:border-birria-ambar"
            >
              <Phone class="h-4 w-4 text-amber-300" />
              <span>Llamar</span>
            </a>
            <a
              :href="`https://wa.me/${cleanPhone(orden.telefono)}`"
              target="_blank"
              rel="noopener"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-emerald-600/40 bg-emerald-950/60 px-3 text-xs font-bold text-emerald-200 hover:bg-emerald-900/60"
            >
              <MessageCircle class="h-4 w-4" />
              <span>WhatsApp</span>
            </a>
          </div>
        </div>

        <!-- Dirección, Referencias y Botón Maps -->
        <div class="rounded-xl border border-stone-800 bg-stone-950/80 p-3 space-y-2">
          <div class="flex items-start gap-2">
            <MapPin class="mt-0.5 h-4 w-4 shrink-0 text-amber-400" />
            <div class="min-w-0 flex-1 space-y-1">
              <p class="text-sm font-semibold text-stone-100">
                {{ orden.direccion_entrega || 'Dirección pendiente de confirmar' }}
              </p>
              <p v-if="orden.referencias_domicilio" class="text-xs text-amber-200/90">
                Ref: {{ orden.referencias_domicilio }}
              </p>
              <p v-if="orden.distancia_km" class="text-[11px] text-stone-400">
                Distancia aprox.: {{ orden.distancia_km }} km
              </p>
            </div>
          </div>

          <a
            v-if="buildMapsUrl(orden)"
            :href="buildMapsUrl(orden)!"
            target="_blank"
            rel="noopener"
            class="flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-sky-500/40 bg-sky-950/70 px-4 text-sm font-bold text-sky-100 hover:bg-sky-900/70"
          >
            <Navigation class="h-4 w-4" />
            <span>Abrir en Maps</span>
            <ExternalLink class="h-3.5 w-3.5 opacity-80" />
          </a>
        </div>

        <!-- Productos y Notas -->
        <div class="rounded-xl border border-stone-800 bg-stone-950/60 p-3 space-y-1.5">
          <p class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-stone-400">
            <Package class="h-3.5 w-3.5" />
            <span>Productos del pedido</span>
          </p>
          <ul class="space-y-1 text-xs text-stone-200">
            <li v-for="prod in orden.productos" :key="prod.id" class="space-y-0.5">
              <p class="font-semibold">{{ prod.cantidad }}x {{ prod.nombre_snapshot }}</p>
              <p v-if="prod.componentes.length" class="pl-3 text-[11px] text-stone-400">
                {{ prod.componentes.map((c) => `${c.cantidad}x ${c.nombre_snapshot}`).join(', ') }}
              </p>
              <p v-if="prod.modificadores.length" class="pl-3 text-[11px] text-amber-200/80">
                + {{ prod.modificadores.map((m) => m.nombre_snapshot).join(', ') }}
              </p>
              <p v-if="prod.notas" class="pl-3 text-[11px] italic text-amber-300">Nota: {{ prod.notas }}</p>
            </li>
          </ul>
          <p v-if="orden.notas" class="mt-2 rounded-lg bg-amber-950/40 px-2.5 py-1.5 text-xs text-amber-200">
            Nota orden: {{ orden.notas }}
          </p>
        </div>

        <!-- Asignación de Repartidor -->
        <div v-if="orden.reparto && orden.reparto.repartidor_id" class="flex items-center gap-2 rounded-xl border border-stone-800 bg-stone-950 px-3 py-2 text-xs">
          <UserCheck class="h-4 w-4 shrink-0" :class="tomadoPorOtro(orden) ? 'text-amber-300' : 'text-emerald-300'" />
          <span class="text-stone-300">
            {{
              tomadoPorOtro(orden)
                ? `Tomado por ${orden.reparto.repartidor_nombre ?? 'otro compañero'}`
                : 'Asignado a ti'
            }}
          </span>
        </div>

        <!-- Acciones principales -->
        <div v-if="puedeActualizar" class="pt-1">
          <button
            v-if="orden.estado_operativo === 'lista' && !tomadoPorOtro(orden)"
            type="button"
            :disabled="reparto.actualizandoId === orden.id"
            class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-birria-guinda px-4 text-sm font-extrabold text-amber-100 shadow hover:bg-birria-guinda/90 cursor-pointer disabled:opacity-50"
            @click="reparto.tomarEntrega(orden.id)"
          >
            <Bike class="h-5 w-5" />
            <span>{{ reparto.actualizandoId === orden.id ? 'Asignando...' : 'Tomar y salir a entregar' }}</span>
          </button>

          <button
            v-else-if="orden.estado_operativo === 'en_reparto' && (!tomadoPorOtro(orden) || auth.hasPermission('pos.ordenes.crear'))"
            type="button"
            :disabled="reparto.actualizandoId === orden.id"
            class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 text-sm font-extrabold text-white shadow hover:bg-emerald-600 cursor-pointer disabled:opacity-50"
            @click="reparto.marcarEntregada(orden.id)"
          >
            <CheckCircle2 class="h-5 w-5" />
            <span>{{ reparto.actualizandoId === orden.id ? 'Guardando...' : 'Marcar Entregada' }}</span>
          </button>

          <div
            v-else-if="orden.estado_operativo === 'en_cocina'"
            class="flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-stone-800 bg-stone-950 text-xs font-semibold text-stone-400"
          >
            <Clock class="h-4 w-4" />
            <span>Esperando a que cocina termine de preparar</span>
          </div>
        </div>
      </article>
    </div>

    <!-- Modal Traccar Client (OsmAnd) -->
    <div
      v-if="showTraccarModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
      @click.self="showTraccarModal = false"
    >
      <div class="w-full max-w-md rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-4 shadow-2xl">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-stone-100">Tracking en 2do plano (Traccar Client)</h3>
          <button type="button" class="text-stone-400 hover:text-stone-100 cursor-pointer" @click="showTraccarModal = false">
            <X class="h-5 w-5" />
          </button>
        </div>

        <p class="text-xs text-stone-300">
          Para enviar tu ubicación mientras usas Google Maps u otra app, instala <strong>Traccar Client</strong> y configura:
        </p>

        <div class="space-y-2 text-xs">
          <div class="rounded-xl border border-stone-800 bg-stone-950 p-3 space-y-1">
            <span class="text-[11px] font-bold text-stone-400">URL del Servidor (OsmAnd):</span>
            <div class="flex items-center justify-between gap-2">
              <code class="break-all text-sky-300">{{ osmandEndpointUrl }}</code>
              <button
                type="button"
                class="shrink-0 rounded-lg border border-stone-700 px-2 py-1 text-[11px] font-bold text-stone-200 hover:border-birria-ambar cursor-pointer"
                @click="copiarTexto(osmandEndpointUrl)"
              >
                <Copy class="h-3.5 w-3.5" />
              </button>
            </div>
          </div>

          <div class="rounded-xl border border-stone-800 bg-stone-950 p-3 space-y-1">
            <span class="text-[11px] font-bold text-stone-400">Identificador del dispositivo (Token):</span>
            <div class="flex items-center justify-between gap-2">
              <code class="break-all text-amber-300">{{ reparto.miEstado?.tracking_token || 'Sin token' }}</code>
              <button
                v-if="reparto.miEstado?.tracking_token"
                type="button"
                class="shrink-0 rounded-lg border border-stone-700 px-2 py-1 text-[11px] font-bold text-stone-200 hover:border-birria-ambar cursor-pointer"
                @click="copiarTexto(reparto.miEstado.tracking_token)"
              >
                <Copy class="h-3.5 w-3.5" />
              </button>
            </div>
          </div>
        </div>

        <p v-if="copiadoTraccar" class="text-xs font-semibold text-emerald-300">Copiado al portapapeles.</p>

        <div class="flex items-center justify-end gap-2 pt-1">
          <button
            type="button"
            class="min-h-10 rounded-xl border border-amber-500/40 bg-amber-950/50 px-3 text-xs font-bold text-amber-200 hover:bg-amber-900/50 cursor-pointer"
            @click="reparto.regenerarTrackingToken()"
          >
            Regenerar token
          </button>
          <button
            type="button"
            class="min-h-10 rounded-xl bg-stone-800 px-4 text-xs font-bold text-stone-200 hover:bg-stone-700 cursor-pointer"
            @click="showTraccarModal = false"
          >
            Cerrar
          </button>
        </div>
      </div>
    </div>
  </section>
</template>
