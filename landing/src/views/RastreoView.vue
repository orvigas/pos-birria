<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { Bike, CheckCircle2, Clock, MapPin } from '@lucide/vue'
import {
  cargarRastreoPublico,
  formatearHoraMexico,
  RastreoFinalizadoError,
  type RastreoPublicoData,
} from '../rastreo'

const props = defineProps<{ token: string }>()

const data = ref<RastreoPublicoData | null>(null)
const loading = ref(true)
const finalizado = ref(false)
const error = ref<string | null>(null)

const mapContainer = ref<HTMLElement | null>(null)
let mapInstance: L.Map | null = null
let markersLayer: L.LayerGroup | null = null
let pollTimer: ReturnType<typeof setInterval> | null = null

const horaEstimada = computed(() => formatearHoraMexico(data.value?.eta_estimada_en ?? null))

function renderMap(): void {
  if (!data.value || !mapContainer.value) return
  const { origen, destino, ubicacion_actual } = data.value

  if (!mapInstance) {
    mapInstance = L.map(mapContainer.value).setView([origen.latitud, origen.longitud], 14)
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap contributors',
      maxZoom: 19,
    }).addTo(mapInstance)
    markersLayer = L.layerGroup().addTo(mapInstance)
  }

  if (!markersLayer) return
  markersLayer.clearLayers()

  const bounds: L.LatLngExpression[] = [[origen.latitud, origen.longitud]]

  L.circleMarker([origen.latitud, origen.longitud], {
    radius: 8,
    color: '#f59e0b',
    fillColor: '#7c2d12',
    fillOpacity: 0.9,
  })
    .bindPopup(`<strong>${origen.nombre}</strong>`)
    .addTo(markersLayer)

  if (destino.latitud !== null && destino.longitud !== null) {
    const destPos: L.LatLngExpression = [destino.latitud, destino.longitud]
    bounds.push(destPos)
    L.circleMarker(destPos, {
      radius: 8,
      color: '#10b981',
      fillColor: '#059669',
      fillOpacity: 0.9,
    })
      .bindPopup('<strong>Tu domicilio</strong>')
      .addTo(markersLayer)
  }

  if (ubicacion_actual) {
    const driverPos: L.LatLngExpression = [ubicacion_actual.latitud, ubicacion_actual.longitud]
    bounds.push(driverPos)
    L.circleMarker(driverPos, {
      radius: 10,
      color: '#38bdf8',
      fillColor: '#0284c7',
      fillOpacity: 0.95,
    })
      .bindPopup(`<strong>Repartidor${data.value.repartidor_nombre ? `: ${data.value.repartidor_nombre}` : ''}</strong>`)
      .addTo(markersLayer)
  }

  if (bounds.length > 1) {
    mapInstance.fitBounds(L.latLngBounds(bounds), { padding: [36, 36], maxZoom: 16 })
  }
  mapInstance.invalidateSize()
}

async function fetchEstado(): Promise<void> {
  try {
    const res = await cargarRastreoPublico(props.token)
    data.value = res
    finalizado.value = false
    error.value = null
    await nextTick()
    renderMap()
  } catch (err) {
    if (err instanceof RastreoFinalizadoError) {
      finalizado.value = true
      if (pollTimer !== null) {
        clearInterval(pollTimer)
        pollTimer = null
      }
    } else {
      error.value = err instanceof Error ? err.message : 'Error al consultar el rastreo.'
    }
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void fetchEstado()
  pollTimer = setInterval(() => {
    void fetchEstado()
  }, 10000)
})

onUnmounted(() => {
  if (pollTimer !== null) {
    clearInterval(pollTimer)
    pollTimer = null
  }
  if (mapInstance) {
    mapInstance.remove()
    mapInstance = null
    markersLayer = null
  }
})
</script>

<template>
  <main class="min-h-screen bg-stone-950 text-stone-100 flex flex-col items-center justify-center p-4">
    <div class="w-full max-w-xl rounded-3xl border border-stone-800 bg-stone-900/95 p-5 space-y-4 shadow-2xl">
      <div class="flex items-center justify-between border-b border-stone-800 pb-3">
        <div class="flex items-center gap-2.5">
          <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-500/20 text-amber-400">
            <Bike class="h-5 w-5" />
          </div>
          <div>
            <h1 class="text-base font-extrabold text-amber-300">Birriería El Muñeco</h1>
            <p class="text-xs text-stone-400">Seguimiento en vivo de tu pedido</p>
          </div>
        </div>
        <a
          href="/"
          class="rounded-xl border border-stone-700 px-3 py-1.5 text-xs font-semibold text-stone-300 hover:border-amber-400"
        >
          Ver menú
        </a>
      </div>

      <div v-if="loading" class="py-12 text-center text-sm text-stone-400">
        Cargando ubicación de tu pedido...
      </div>

      <div v-else-if="finalizado" class="py-10 text-center space-y-3">
        <CheckCircle2 class="mx-auto h-12 w-12 text-emerald-400" />
        <h2 class="text-lg font-bold text-stone-100">¡Pedido entregado!</h2>
        <p class="text-sm text-stone-400">
          Este pedido ya fue entregado o el enlace de rastreo expiró. ¡Gracias por tu preferencia!
        </p>
        <a
          href="/"
          class="inline-flex items-center justify-center rounded-xl bg-amber-500 px-5 py-2.5 text-xs font-extrabold text-stone-950 hover:bg-amber-400"
        >
          Volver al inicio
        </a>
      </div>

      <div v-else-if="error" class="rounded-xl border border-red-500/40 bg-red-950/60 p-4 text-xs text-red-200">
        {{ error }}
      </div>

      <template v-else-if="data">
        <div class="grid grid-cols-2 gap-3 rounded-2xl border border-stone-800 bg-stone-950/80 p-3.5 text-xs">
          <div>
            <span class="text-stone-400">Pedido</span>
            <p class="text-base font-extrabold text-amber-300">{{ data.folio }}</p>
            <p v-if="data.repartidor_nombre" class="text-[11px] text-stone-400">
              Repartidor: {{ data.repartidor_nombre }}
            </p>
          </div>
          <div class="text-right">
            <span class="inline-flex items-center gap-1 text-stone-400">
              <Clock class="h-3.5 w-3.5 text-sky-400" />
              <span>Tiempo estimado</span>
            </span>
            <p v-if="data.eta_min_minutos && data.eta_max_minutos" class="text-base font-extrabold text-sky-300">
              {{ data.eta_min_minutos }}–{{ data.eta_max_minutos }} min
            </p>
            <p v-if="horaEstimada" class="text-[11px] text-stone-400">
              Llega aprox. {{ horaEstimada }} hrs
            </p>
          </div>
        </div>

        <div ref="mapContainer" class="h-80 w-full rounded-2xl border border-stone-800 bg-stone-950 overflow-hidden" />

        <p class="flex items-center justify-center gap-1.5 text-[11px] text-stone-400">
          <MapPin class="h-3.5 w-3.5 text-sky-400" />
          <span>Actualización automática cada 10 segundos</span>
        </p>
      </template>
    </div>
  </main>
</template>
