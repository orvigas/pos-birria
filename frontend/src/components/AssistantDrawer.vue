<script setup lang="ts">
import { driver } from 'driver.js'
import 'driver.js/dist/driver.css'
import { computed, ref, watch } from 'vue'
import {
  searchAssistantGuides,
  type AssistantGuide,
  type PosTab,
} from '../data/assistantGuides'

const props = defineProps<{
  open: boolean
  activeTab: PosTab
  roles: string[]
}>()

const emit = defineEmits<{
  (e: 'close'): void
}>()

const query = ref('')
const expandedId = ref<string | null>(null)

const results = computed(() => searchAssistantGuides(query.value, props.activeTab, props.roles))

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen && !expandedId.value && results.value[0]) {
      expandedId.value = results.value[0].id
    }
  },
)

function toggleGuide(id: string): void {
  expandedId.value = expandedId.value === id ? null : id
}

function startTour(guide: AssistantGuide): void {
  if (!guide.tour || guide.tour.length === 0) return

  const availableSteps = guide.tour
    .filter((step) => document.querySelector(step.element) !== null)
    .map((step) => ({
      element: step.element,
      popover: {
        title: step.title,
        description: step.description,
      },
    }))

  if (availableSteps.length === 0) return

  emit('close')
  const tour = driver({
    showProgress: true,
    nextBtnText: 'Siguiente',
    prevBtnText: 'Anterior',
    doneBtnText: 'Listo',
    progressText: '{{current}} de {{total}}',
    steps: availableSteps,
  })
  tour.drive()
}
</script>

<template>
  <div
    v-if="open"
    class="fixed inset-0 z-50 flex justify-end bg-black/60 backdrop-blur-xs"
    @click.self="emit('close')"
  >
    <aside
      class="flex h-full w-full max-w-md flex-col border-l border-birria-ambar/30 bg-stone-950 text-stone-100 shadow-2xl"
      role="dialog"
      aria-label="Asistente de ayuda del POS"
    >
      <div class="flex items-center justify-between border-b border-stone-800 px-4 py-3.5">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-widest text-birria-dorado">
            Asistente Offline
          </p>
          <h2 class="text-base font-bold text-stone-100">¿En qué te ayudo?</h2>
        </div>
        <button
          type="button"
          class="min-h-10 rounded-xl border border-stone-700 bg-stone-900 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-800 cursor-pointer"
          @click="emit('close')"
        >
          Cerrar
        </button>
      </div>

      <div class="border-b border-stone-800 p-4">
        <input
          v-model="query"
          type="search"
          placeholder="Escribe tu duda (ej. comprobante, offline, CLABE)..."
          class="w-full rounded-xl border border-stone-700 bg-stone-900 px-3.5 py-2.5 text-sm text-stone-100 placeholder-stone-400 focus:border-birria-ambar focus:outline-none"
        >
        <p class="mt-2 text-[11px] text-stone-400">
          {{ query.trim() ? `${results.length} resultado(s) para "${query.trim()}"` : `Sugerencias para la vista actual (${results.length})` }}
        </p>
      </div>

      <div class="flex-1 space-y-2.5 overflow-y-auto p-4">
        <div
          v-if="results.length === 0"
          class="rounded-2xl border border-stone-800 bg-stone-900/60 p-4 text-center text-xs text-stone-400"
        >
          No encontré una guía exacta. Prueba con palabras como <strong>turno</strong>,
          <strong>comprobante</strong>, <strong>offline</strong> o <strong>cancelar</strong>.
        </div>

        <article
          v-for="guide in results"
          :key="guide.id"
          class="overflow-hidden rounded-2xl border border-stone-800 bg-stone-900/80 transition"
        >
          <button
            type="button"
            class="flex w-full items-start justify-between gap-3 px-4 py-3 text-left cursor-pointer hover:bg-stone-800/70"
            @click="toggleGuide(guide.id)"
          >
            <div>
              <p class="text-sm font-bold text-amber-100">{{ guide.title }}</p>
              <p class="mt-0.5 text-xs text-stone-400">{{ guide.summary }}</p>
            </div>
            <span class="mt-0.5 text-xs font-bold text-birria-dorado">
              {{ expandedId === guide.id ? '▲' : '▼' }}
            </span>
          </button>

          <div
            v-if="expandedId === guide.id"
            class="border-t border-stone-800 bg-stone-950/60 px-4 py-3"
          >
            <ol class="list-decimal space-y-1.5 pl-4 text-xs leading-relaxed text-stone-200">
              <li v-for="(step, idx) in guide.steps" :key="idx">
                {{ step }}
              </li>
            </ol>

            <button
              v-if="guide.tour && guide.tour.length > 0"
              type="button"
              class="mt-3 w-full min-h-10 rounded-xl border border-birria-ambar/60 bg-birria-guinda px-3 text-xs font-bold text-amber-100 hover:bg-birria-guinda-light cursor-pointer"
              @click="startTour(guide)"
            >
              Iniciar guía visual paso a paso
            </button>
          </div>
        </article>
      </div>
    </aside>
  </div>
</template>
