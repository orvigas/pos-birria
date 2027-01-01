<script setup lang="ts">
defineProps<{ cambio: string; detalle: string }>()
const emit = defineEmits<{ cerrar: [] }>()
</script>

<template>
  <div
    role="status"
    data-testid="aviso-cambio"
    class="fixed inset-x-3 top-3 z-40 mx-auto flex max-w-md items-center justify-between gap-3 rounded-2xl border border-emerald-500 bg-emerald-950 p-4 shadow-2xl"
  >
    <div class="min-w-0">
      <p class="text-xs text-emerald-200">{{ detalle }}</p>
      <p class="text-3xl font-extrabold tabular-nums text-emerald-200">Cambio ${{ cambio }}</p>
    </div>
    <button
      type="button"
      class="min-h-12 shrink-0 rounded-xl bg-emerald-700 px-5 text-sm font-bold text-white cursor-pointer"
      @click="emit('cerrar')"
    >
      Listo
    </button>
  </div>
</template>
