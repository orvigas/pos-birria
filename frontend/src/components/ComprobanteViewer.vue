<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
  ExternalLink,
  Maximize2,
  RotateCw,
  X,
  ZoomIn,
  ZoomOut,
} from '@lucide/vue'

const props = defineProps<{
  blobUrl: string | null
  mimeType: string
  loading: boolean
}>()

const MIN_ZOOM = 0.5
const MAX_ZOOM = 4
const ZOOM_STEP = 0.35

const zoom = ref(1)
const rotacion = ref(0)
const panX = ref(0)
const panY = ref(0)
const dragging = ref(false)
const fullscreen = ref(false)

let dragStartX = 0
let dragStartY = 0
let panStartX = 0
let panStartY = 0

const esImagen = computed(() => props.mimeType.startsWith('image/'))
const zoomPorcentaje = computed(() => `${Math.round(zoom.value * 100)}%`)

const estiloImagen = computed(() => ({
  transform: `translate3d(${panX.value}px, ${panY.value}px, 0) scale(${zoom.value}) rotate(${rotacion.value}deg)`,
  transition: dragging.value ? 'none' : 'transform 140ms ease-out',
}))

watch(
  () => props.blobUrl,
  () => {
    resetVista()
    fullscreen.value = false
  },
)

function clampZoom(valor: number): number {
  return Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, Math.round(valor * 100) / 100))
}

function acercar(): void {
  zoom.value = clampZoom(zoom.value + ZOOM_STEP)
}

function alejar(): void {
  const next = clampZoom(zoom.value - ZOOM_STEP)
  zoom.value = next
  if (next <= 1) {
    panX.value = 0
    panY.value = 0
  }
}

function rotar(): void {
  rotacion.value = (rotacion.value + 90) % 360
}

function resetVista(): void {
  zoom.value = 1
  rotacion.value = 0
  panX.value = 0
  panY.value = 0
}

function toggleDobleZoom(): void {
  if (zoom.value > 1.2) {
    resetVista()
  } else {
    zoom.value = 2.25
  }
}

function onWheel(event: WheelEvent): void {
  if (!esImagen.value) return
  event.preventDefault()
  const delta = event.deltaY < 0 ? 0.25 : -0.25
  const next = clampZoom(zoom.value + delta)
  zoom.value = next
  if (next <= 1) {
    panX.value = 0
    panY.value = 0
  }
}

function onPointerDown(event: PointerEvent): void {
  if (!esImagen.value || zoom.value <= 1) return
  dragging.value = true
  dragStartX = event.clientX
  dragStartY = event.clientY
  panStartX = panX.value
  panStartY = panY.value
  ;(event.currentTarget as HTMLElement | null)?.setPointerCapture?.(event.pointerId)
}

function onPointerMove(event: PointerEvent): void {
  if (!dragging.value) return
  panX.value = panStartX + (event.clientX - dragStartX)
  panY.value = panStartY + (event.clientY - dragStartY)
}

function onPointerUp(event: PointerEvent): void {
  if (!dragging.value) return
  dragging.value = false
  ;(event.currentTarget as HTMLElement | null)?.releasePointerCapture?.(event.pointerId)
}
</script>

<template>
  <div class="rounded-xl border border-stone-800 bg-stone-950 p-3 space-y-2.5">
    <p v-if="loading" class="py-10 text-center text-xs text-stone-400">
      Cargando comprobante seguro...
    </p>

    <template v-else-if="blobUrl">
      <!-- Barra de herramientas del visor -->
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-800 pb-2">
        <div v-if="esImagen" class="flex flex-wrap items-center gap-1.5">
          <button
            type="button"
            title="Alejar"
            aria-label="Alejar"
            :disabled="zoom <= MIN_ZOOM"
            class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-stone-100 hover:bg-stone-800 cursor-pointer disabled:opacity-40"
            @click="alejar"
          >
            <ZoomOut class="h-4 w-4 shrink-0" />
          </button>
          <button
            type="button"
            title="Restablecer vista (100%)"
            class="min-h-9 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs font-bold tabular-nums text-amber-200 hover:bg-stone-800 cursor-pointer"
            @click="resetVista"
          >
            {{ zoomPorcentaje }}
          </button>
          <button
            type="button"
            title="Acercar"
            aria-label="Acercar"
            :disabled="zoom >= MAX_ZOOM"
            class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-stone-100 hover:bg-stone-800 cursor-pointer disabled:opacity-40"
            @click="acercar"
          >
            <ZoomIn class="h-4 w-4 shrink-0" />
          </button>
          <button
            type="button"
            title="Rotar 90°"
            class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs font-semibold text-stone-200 hover:bg-stone-800 cursor-pointer"
            @click="rotar"
          >
            <RotateCw class="h-3.5 w-3.5 shrink-0" />
            <span>90°</span>
          </button>
        </div>
        <span v-else class="text-xs font-semibold text-stone-300">Comprobante PDF</span>

        <div class="flex items-center gap-1.5">
          <button
            type="button"
            class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-amber-600/60 bg-amber-950/60 px-2.5 text-xs font-bold text-amber-200 hover:bg-amber-900/60 cursor-pointer"
            @click="fullscreen = true"
          >
            <Maximize2 class="h-3.5 w-3.5 shrink-0" />
            <span>Pantalla completa</span>
          </button>
          <a
            :href="blobUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-stone-700 bg-stone-900 px-2.5 text-xs font-semibold text-stone-200 hover:bg-stone-800"
          >
            <ExternalLink class="h-3.5 w-3.5 shrink-0" />
            <span>Abrir</span>
          </a>
        </div>
      </div>

      <!-- Lienzo interactivo embebido -->
      <div
        v-if="esImagen"
        class="relative flex h-80 w-full items-center justify-center overflow-hidden rounded-lg bg-black/60 select-none"
        :class="zoom > 1 ? (dragging ? 'cursor-grabbing touch-none' : 'cursor-grab touch-none') : 'cursor-zoom-in'"
        @wheel="onWheel"
        @dblclick="toggleDobleZoom"
        @pointerdown="onPointerDown"
        @pointermove="onPointerMove"
        @pointerup="onPointerUp"
        @pointercancel="onPointerUp"
      >
        <img
          :src="blobUrl"
          alt="Comprobante de pago"
          draggable="false"
          class="max-h-full max-w-full object-contain will-change-transform"
          :style="estiloImagen"
        />
      </div>

      <iframe
        v-else
        :src="blobUrl"
        title="Comprobante PDF"
        class="h-80 w-full rounded-lg bg-white"
      />

      <p v-if="esImagen" class="text-center text-[11px] text-stone-400">
        Usa los botones de zoom, la rueda del mouse o doble clic para acercar; arrastra para recorrer el comprobante.
      </p>
    </template>

    <p v-else class="py-6 text-center text-xs text-stone-500">
      No se pudo previsualizar el comprobante.
    </p>
  </div>

  <!-- Overlay de Pantalla Completa -->
  <Teleport to="body">
    <div
      v-if="fullscreen && blobUrl"
      class="fixed inset-0 z-[70] flex flex-col bg-black/95 p-3 sm:p-5"
    >
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-stone-800 bg-stone-900/95 px-3 py-2">
        <div v-if="esImagen" class="flex flex-wrap items-center gap-1.5">
          <button
            type="button"
            title="Alejar"
            aria-label="Alejar"
            :disabled="zoom <= MIN_ZOOM"
            class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border border-stone-700 bg-stone-950 px-3 text-stone-100 hover:bg-stone-800 cursor-pointer disabled:opacity-40"
            @click="alejar"
          >
            <ZoomOut class="h-4 w-4 shrink-0" />
          </button>
          <button
            type="button"
            class="min-h-10 rounded-lg border border-stone-700 bg-stone-950 px-3 text-xs font-bold tabular-nums text-amber-200 hover:bg-stone-800 cursor-pointer"
            @click="resetVista"
          >
            {{ zoomPorcentaje }} (Reset)
          </button>
          <button
            type="button"
            title="Acercar"
            aria-label="Acercar"
            :disabled="zoom >= MAX_ZOOM"
            class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border border-stone-700 bg-stone-950 px-3 text-stone-100 hover:bg-stone-800 cursor-pointer disabled:opacity-40"
            @click="acercar"
          >
            <ZoomIn class="h-4 w-4 shrink-0" />
          </button>
          <button
            type="button"
            title="Rotar 90°"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-stone-700 bg-stone-950 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-800 cursor-pointer"
            @click="rotar"
          >
            <RotateCw class="h-4 w-4 shrink-0" />
            <span>Rotar 90°</span>
          </button>
        </div>
        <span v-else class="text-sm font-bold text-stone-200">Comprobante PDF</span>

        <button
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-red-700/70 bg-red-950/80 px-4 text-xs font-bold text-red-100 hover:bg-red-900 cursor-pointer"
          @click="fullscreen = false"
        >
          <X class="h-4 w-4 shrink-0" />
          <span>Cerrar pantalla completa</span>
        </button>
      </div>

      <div
        v-if="esImagen"
        class="relative flex flex-1 items-center justify-center overflow-hidden rounded-xl border border-stone-800 bg-black select-none"
        :class="zoom > 1 ? (dragging ? 'cursor-grabbing touch-none' : 'cursor-grab touch-none') : 'cursor-zoom-in'"
        @wheel="onWheel"
        @dblclick="toggleDobleZoom"
        @pointerdown="onPointerDown"
        @pointermove="onPointerMove"
        @pointerup="onPointerUp"
        @pointercancel="onPointerUp"
      >
        <img
          :src="blobUrl"
          alt="Comprobante de pago en pantalla completa"
          draggable="false"
          class="max-h-full max-w-full object-contain will-change-transform"
          :style="estiloImagen"
        />
      </div>

      <iframe
        v-else
        :src="blobUrl"
        title="Comprobante PDF en pantalla completa"
        class="flex-1 w-full rounded-xl bg-white"
      />
    </div>
  </Teleport>
</template>
