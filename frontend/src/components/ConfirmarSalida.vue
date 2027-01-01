<script setup lang="ts">
import { onMounted, ref } from 'vue'

const quedarme = ref<HTMLButtonElement | null>(null)
onMounted(() => quedarme.value?.focus())

defineProps<{ pendientes: number; offline: boolean; fallo: boolean }>()
const emit = defineEmits<{ confirmar: []; cancelar: [] }>()
</script>

<template>
  <div
    role="dialog"
    aria-modal="true"
    aria-labelledby="salir-titulo"
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"
    @keydown.esc="emit('cancelar')"
  >
    <div class="w-full max-w-sm space-y-3 rounded-2xl border border-stone-700 bg-stone-900 p-5 shadow-2xl">
      <h2 id="salir-titulo" class="text-lg font-bold text-stone-50">¿Cerrar sesión?</h2>
      <p v-if="offline" class="text-sm text-amber-200">
        Sin conexión no puedes salir, porque no podrías volver a entrar.
      </p>
      <p v-else-if="fallo" role="alert" class="text-sm text-amber-200">
        El servidor no respondió. Tu sesión sigue abierta; inténtalo de nuevo en un momento.
      </p>
      <p v-if="pendientes > 0" class="text-sm text-stone-200">
        Hay {{ pendientes }} venta(s) sin sincronizar en este dispositivo. Se conservan aquí.
      </p>
      <div class="grid grid-cols-2 gap-3 pt-1">
        <button
          type="button"
          ref="quedarme"
          class="min-h-12 rounded-xl border border-stone-600 bg-stone-800 text-sm font-semibold text-stone-100 cursor-pointer"
          @click="emit('cancelar')"
        >
          Quedarme
        </button>
        <button
          type="button"
          :disabled="offline"
          class="min-h-12 rounded-xl bg-red-800 text-sm font-semibold text-white cursor-pointer disabled:cursor-not-allowed disabled:opacity-40"
          @click="emit('confirmar')"
        >
          Cerrar sesión
        </button>
      </div>
    </div>
  </div>
</template>
