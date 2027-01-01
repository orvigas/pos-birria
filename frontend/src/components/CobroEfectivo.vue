<script setup lang="ts">
import { computed } from 'vue'
import { centavosAPesos, pesosACentavos } from '../stores/ordenes'

const props = defineProps<{ aPagarCentavos: number; modelValue: string | number }>()
const emit = defineEmits<{ 'update:modelValue': [valor: string] }>()

const BILLETES = [100, 200, 500]
/** El billete igual al total lo cubre «Exacto». */
const billetes = computed(() => BILLETES.filter((b) => b * 100 > props.aPagarCentavos))
const cambio = computed(() => centavosAPesos(Math.max(0, pesosACentavos(props.modelValue) - props.aPagarCentavos)))
</script>

<template>
  <div class="space-y-2">
    <div class="grid grid-cols-4 gap-2">
      <button
        type="button"
        class="min-h-12 rounded-xl border border-stone-600 bg-stone-800 text-sm font-bold text-stone-100 cursor-pointer"
        @click="emit('update:modelValue', centavosAPesos(aPagarCentavos))"
      >
        Exacto
      </button>
      <button
        v-for="b in billetes"
        :key="b"
        type="button"
        class="min-h-12 rounded-xl border border-stone-600 bg-stone-800 text-sm font-bold tabular-nums text-stone-100 cursor-pointer"
        @click="emit('update:modelValue', centavosAPesos(b * 100))"
      >
        ${{ b }}
      </button>
    </div>
    <label class="block text-xs text-stone-300">
      Recibido
      <input
        :value="modelValue"
        type="number"
        inputmode="decimal"
        step="0.01"
        placeholder="Recibido"
        class="mt-1 min-h-12 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-lg font-bold tabular-nums text-stone-100"
        @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
      />
    </label>
    <p data-testid="cambio" class="flex items-baseline justify-between text-sm text-emerald-300">
      <span>Cambio</span>
      <span class="text-3xl font-extrabold tabular-nums">${{ cambio }}</span>
    </p>
  </div>
</template>
