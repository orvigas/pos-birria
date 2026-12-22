<script setup lang="ts">
import { driver } from 'driver.js'
import 'driver.js/dist/driver.css'
import { computed, ref, watch } from 'vue'
import {
  ChevronDown,
  ChevronUp,
  CircleHelp,
  Play,
  Search,
  SearchX,
  X,
} from '@lucide/vue'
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
        <div class="flex items-center gap-2.5">
          <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-birria-ambar/40 bg-birria-guinda/60 text-birria-dorado">
            <CircleHelp class="h-5 w-5" />
          </span>
          <div>
            <p class="text-[11px] font-semibold uppercase tracking-widest text-birria-dorado">
              Asistente Offline
            </p>
            <h2 class="text-base font-bold text-stone-100">¿En qué te ayudo?</h2>
          </div>
        </div>
        <button
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-900 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-800 cursor-pointer"
          @click="emit('close')"
        >
          <X class="h-4 w-4 shrink-0" />
          <span>Cerrar</span>
        </button>
      </div>

      <div class="border-b border-stone-800 p-4">
        <div class="relative">
          <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" />
          <input
            v-model="query"
            type="search"
            placeholder="Escribe tu duda (ej. comprobante, offline, CLABE)..."
            class="w-full rounded-xl border border-stone-700 bg-stone-900 py-2.5 pl-9 pr-3.5 text-sm text-stone-100 placeholder-stone-400 focus:border-birria-ambar focus:outline-none"
          >
        </div>
        <p class="mt-2 text-[11px] text-stone-400">
          {{ query.trim() ? `${results.length} resultado(s) para "${query.trim()}"` : `Sugerencias para la vista actual (${results.length})` }}
        </p>
      </div>

      <div class="flex-1 space-y-2.5 overflow-y-auto p-4">
        <div
          v-if="results.length === 0"
          class="flex flex-col items-center gap-2 rounded-2xl border border-stone-800 bg-stone-900/60 p-4 text-center text-xs text-stone-400"
        >
          <SearchX class="h-6 w-6 text-stone-500" />
          <p>
            No encontré una guía exacta. Prueba con palabras como <strong>turno</strong>,
            <strong>comprobante</strong>, <strong>offline</strong> o <strong>cancelar</strong>.
          </p>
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
            <span class="mt-0.5 text-birria-dorado">
              <ChevronUp v-if="expandedId === guide.id" class="h-4 w-4 shrink-0" />
              <ChevronDown v-else class="h-4 w-4 shrink-0" />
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
              class="mt-3 inline-flex min-h-10 w-full items-center justify-center gap-1.5 rounded-xl border border-birria-ambar/60 bg-birria-guinda px-3 text-xs font-bold text-amber-100 hover:bg-birria-guinda-light cursor-pointer"
              @click="startTour(guide)"
            >
              <Play class="h-3.5 w-3.5 shrink-0" />
              <span>Iniciar guía visual paso a paso</span>
            </button>
          </div>
        </article>
      </div>
    </aside>
  </div>
</template>
