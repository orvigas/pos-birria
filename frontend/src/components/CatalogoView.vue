<script setup lang="ts">
import { onMounted } from 'vue'
import { useCatalogoStore } from '../stores/catalogo'

const catalogo = useCatalogoStore()

onMounted(async () => {
  await catalogo.hidratarDesdeDexie()
  await catalogo.sincronizarCatalogo()
})
</script>

<template>
  <section class="w-full max-w-5xl space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <div class="flex-1 min-w-52">
        <input
          v-model="catalogo.busqueda"
          type="search"
          placeholder="Buscar producto o combo..."
          class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3.5 text-sm text-stone-100 focus:border-birria-ambar focus:outline-none"
        />
      </div>

      <div class="flex items-center gap-3">
        <span v-if="catalogo.lastSyncedAt" class="text-xs text-stone-400">
          Sync: {{ new Date(catalogo.lastSyncedAt).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }) }}
        </span>
        <button
          type="button"
          :disabled="catalogo.loading"
          class="min-h-11 rounded-xl border border-birria-ambar/40 bg-birria-guinda px-4 text-xs font-bold text-amber-100 hover:bg-birria-guinda-dark disabled:opacity-50 cursor-pointer"
          @click="catalogo.sincronizarCatalogo"
        >
          {{ catalogo.loading ? 'Sincronizando...' : 'Sincronizar' }}
        </button>
      </div>
    </div>

    <p v-if="catalogo.error" class="rounded-xl border border-amber-700/60 bg-amber-950/50 px-4 py-2.5 text-xs text-amber-200">
      {{ catalogo.error }}
    </p>

    <!-- Pestañas táctiles de categorías -->
    <nav class="flex flex-wrap gap-2" aria-label="Categorías del catálogo">
      <button
        type="button"
        class="min-h-11 rounded-xl border px-4 text-sm font-semibold cursor-pointer transition"
        :class="catalogo.categoriaSeleccionadaId === null
          ? 'border-birria-ambar bg-birria-guinda text-amber-100'
          : 'border-stone-700 bg-stone-900 text-stone-300 hover:bg-stone-800'"
        @click="catalogo.categoriaSeleccionadaId = null"
      >
        Todos
      </button>
      <button
        v-for="cat in catalogo.categorias"
        :key="cat.id"
        type="button"
        class="min-h-11 rounded-xl border px-4 text-sm font-semibold cursor-pointer transition"
        :class="catalogo.categoriaSeleccionadaId === cat.id
          ? 'border-birria-ambar bg-birria-guinda text-amber-100'
          : 'border-stone-700 bg-stone-900 text-stone-300 hover:bg-stone-800'"
        @click="catalogo.categoriaSeleccionadaId = cat.id"
      >
        {{ cat.nombre }}
      </button>
    </nav>

    <!-- Cuadrícula táctil de productos -->
    <div v-if="catalogo.productosVisibles.length === 0" class="rounded-2xl border border-stone-800 bg-stone-900/60 p-8 text-center text-sm text-stone-400">
      No hay productos disponibles para los filtros seleccionados.
    </div>

    <div v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
      <article
        v-for="prod in catalogo.productosVisibles"
        :key="prod.id"
        class="flex min-h-28 flex-col justify-between rounded-2xl border border-stone-800 bg-stone-900/95 p-4 hover:border-birria-ambar/50 transition"
      >
        <div>
          <div class="flex items-start justify-between gap-2">
            <h3 class="text-sm font-bold leading-snug text-stone-100">
              {{ prod.nombre }}
            </h3>
            <span
              v-if="prod.tipo === 'combo'"
              class="shrink-0 rounded-md bg-amber-950 px-1.5 py-0.5 text-[10px] font-bold uppercase text-birria-dorado border border-amber-700/50"
            >
              Combo
            </span>
            <span
              v-else-if="prod.tipo === 'especial'"
              class="shrink-0 rounded-md bg-stone-800 px-1.5 py-0.5 text-[10px] font-bold uppercase text-stone-300"
            >
              Custom
            </span>
          </div>
          <p v-if="prod.combo_grupos.length > 0" class="mt-1 text-[11px] text-stone-400">
            {{ prod.combo_grupos.map((g) => g.nombre).join(' · ') }}
          </p>
        </div>

        <p class="mt-3 text-lg font-extrabold tabular-nums text-birria-dorado">
          {{ prod.tipo === 'especial' ? 'Precio libre' : `$${prod.precio_efectivo_mxn}` }}
        </p>
      </article>
    </div>
  </section>
</template>
