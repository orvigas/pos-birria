<script setup lang="ts">
import type { MetodoPagoPos } from '../stores/ordenes'

defineProps<{ metodos: MetodoPagoPos[]; modelValue: number | null; etiqueta: string }>()
const emit = defineEmits<{ 'update:modelValue': [id: number] }>()
</script>

<template>
  <div role="group" :aria-label="etiqueta" class="flex flex-wrap gap-2">
    <button
      v-for="mp in metodos"
      :key="mp.id"
      type="button"
      :aria-pressed="mp.id === modelValue"
      class="min-h-12 min-w-24 flex-1 rounded-xl border px-3 text-sm font-bold cursor-pointer"
      :class="mp.id === modelValue ? 'border-birria-dorado bg-birria-dorado/20 text-birria-dorado' : 'border-stone-700 bg-stone-950 text-stone-300'"
      @click="emit('update:modelValue', mp.id)"
    >
      {{ mp.nombre }}
    </button>
  </div>
</template>
