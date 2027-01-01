<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useAdminStore } from '../stores/admin'

const admin = useAdminStore()
const valores = ref<Record<number, string>>({})
const aviso = ref<string | null>(null)

// Inmediato: un campo vacío significa «borrar la regla», así que nunca debe verse vacío por carga
watch(
  () => admin.combos,
  (combos) => {
    valores.value = Object.fromEntries(
      combos.flatMap((c) => c.grupos).map((g) => [g.id, g.precio_incluido_mxn ?? '']),
    )
  },
  { immediate: true },
)

async function guardar(grupoId: number): Promise<void> {
  aviso.value = null
  // type="number" puede entregar un número
  const valor = String(valores.value[grupoId] ?? '').trim()
  if (await admin.guardarPrecioIncluido(grupoId, valor === '' ? null : valor)) {
    aviso.value = 'Precio incluido guardado.'
  }
}

onMounted(() => void admin.cargarCombos())
</script>

<template>
  <div class="space-y-4">
    <p class="text-xs text-stone-400">
      El cliente paga la diferencia entre el precio del producto elegido y el <strong>precio incluido</strong>.
      Deja el campo vacío para usar el extra capturado a mano (bebidas).
    </p>
    <p v-if="aviso" class="rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">{{ aviso }}</p>
    <p v-if="admin.error" role="alert" class="rounded-xl border border-red-700/60 bg-red-950/50 px-4 py-2.5 text-xs text-red-200">{{ admin.error }}</p>

    <section v-for="combo in admin.combos" :key="combo.id" class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3">
      <h3 class="text-sm font-bold text-birria-dorado">{{ combo.nombre }} · ${{ combo.precio_base_mxn }}</h3>
      <form
        v-for="grupo in combo.grupos"
        :key="grupo.id"
        :data-testid="`guardar-grupo-${grupo.id}`"
        class="flex flex-wrap items-end gap-2"
        @submit.prevent="guardar(grupo.id)"
      >
        <label class="flex-1 min-w-48 space-y-1 text-xs text-stone-300">
          <span>{{ grupo.nombre }} · {{ grupo.producto_ids.length }} opciones · precio incluido</span>
          <input
            v-model="valores[grupo.id]"
            :name="`precio_incluido_${grupo.id}`"
            type="number"
            step="0.01"
            min="0"
            placeholder="Extra manual"
            class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
          />
        </label>
        <button type="submit" :disabled="admin.loading" class="min-h-11 rounded-xl bg-birria-guinda px-4 text-xs font-bold text-amber-100 cursor-pointer">
          Guardar
        </button>
      </form>
    </section>
    <p v-if="!admin.loading && admin.combos.length === 0" class="text-xs text-stone-400">No hay combos con opciones.</p>
  </div>
</template>
