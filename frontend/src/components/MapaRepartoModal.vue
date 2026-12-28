<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { MapPin, RefreshCw, X } from '@lucide/vue'
import { useRepartoStore } from '../stores/reparto'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()

const repartoStore = useRepartoStore()
const mapContainer = ref<HTMLElement | null>(null)
let mapInstance: L.Map | null = null
let markersLayer: L.LayerGroup | null = null
let pollTimer: ReturnType<typeof setInterval> | null = null

const ORIGIN_LAT = 18.818236
const ORIGIN_LNG = -98.969145

function renderMarkers(): void {
  if (!mapInstance || !markersLayer) return
  markersLayer.clearLayers()

  L.circleMarker([ORIGIN_LAT, ORIGIN_LNG], {
    radius: 8,
    color: '#f59e0b',
    fillColor: '#7c2d12',
    fillOpacity: 0.9,
  })
    .bindPopup('<strong>Birriería El Muñeco</strong><br/>Local')
    .addTo(markersLayer)

  const bounds: L.LatLngExpression[] = [[ORIGIN_LAT, ORIGIN_LNG]]

  for (const rep of repartoStore.disponibles) {
    if (!rep.ubicacion) continue
    const pos: L.LatLngExpression = [rep.ubicacion.latitud, rep.ubicacion.longitud]
    bounds.push(pos)
    L.circleMarker(pos, {
      radius: 9,
      color: rep.estado === 'EN_RUTA' ? '#38bdf8' : '#34d399',
      fillColor: rep.estado === 'EN_RUTA' ? '#0284c7' : '#059669',
      fillOpacity: 0.95,
    })
      .bindPopup(
        `<strong>${rep.nombre}</strong><br/>Estado: ${rep.estado}<br/>Entregas hoy: ${rep.entregas_turno}`,
      )
      .addTo(markersLayer)
  }

  if (bounds.length > 1) {
    mapInstance.fitBounds(L.latLngBounds(bounds), { padding: [36, 36], maxZoom: 15 })
  }
}

async function initMap(): Promise<void> {
  await nextTick()
  if (!mapContainer.value) return
  if (!mapInstance) {
    mapInstance = L.map(mapContainer.value).setView([ORIGIN_LAT, ORIGIN_LNG], 14)
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap contributors',
      maxZoom: 19,
    }).addTo(mapInstance)
    markersLayer = L.layerGroup().addTo(mapInstance)
  }
  await repartoStore.cargarDisponibles()
  renderMarkers()
  mapInstance.invalidateSize()
}

function cleanup(): void {
  if (pollTimer !== null) {
    clearInterval(pollTimer)
    pollTimer = null
  }
  if (mapInstance) {
    mapInstance.remove()
    mapInstance = null
    markersLayer = null
  }
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      void initMap()
      pollTimer = setInterval(async () => {
        await repartoStore.cargarDisponibles()
        renderMarkers()
      }, 10000)
    } else {
      cleanup()
    }
  },
)

onUnmounted(cleanup)
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
      @click.self="emit('close')"
    >
      <div class="w-full max-w-2xl rounded-2xl border border-stone-700 bg-stone-900 p-4 space-y-3 shadow-2xl">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2">
            <MapPin class="h-5 w-5 text-amber-400" />
            <h3 class="text-base font-bold text-stone-100">Mapa de Reparto en Vivo</h3>
          </div>
          <div class="flex items-center gap-2">
            <button
              type="button"
              class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-stone-700 px-2.5 text-xs font-semibold text-stone-200 hover:border-birria-ambar cursor-pointer"
              @click="repartoStore.cargarDisponibles().then(renderMarkers)"
            >
              <RefreshCw class="h-3.5 w-3.5" />
              <span>Actualizar</span>
            </button>
            <button type="button" class="text-stone-400 hover:text-stone-100 cursor-pointer" @click="emit('close')">
              <X class="h-5 w-5" />
            </button>
          </div>
        </div>

        <div ref="mapContainer" class="h-80 w-full rounded-xl border border-stone-800 bg-stone-950 overflow-hidden" />

        <div class="flex flex-wrap gap-2 text-xs">
          <span
            v-for="rep in repartoStore.disponibles"
            :key="rep.id"
            class="inline-flex items-center gap-1.5 rounded-lg border border-stone-800 bg-stone-950 px-2.5 py-1 text-stone-200"
          >
            <span
              class="h-2 w-2 rounded-full"
              :class="rep.estado === 'EN_RUTA' ? 'bg-sky-400' : rep.estado === 'DISPONIBLE' ? 'bg-emerald-400' : 'bg-stone-500'"
            />
            <span>{{ rep.nombre }}</span>
            <span class="text-stone-400">({{ rep.estado }} · {{ rep.entregas_turno }} ent.)</span>
          </span>
        </div>
      </div>
    </div>
  </Teleport>
</template>
