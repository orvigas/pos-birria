<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Pencil, Sparkles, Trash2 } from '@lucide/vue'
import { useAdminStore, type ReglaUpsell } from '../stores/admin'
import { useCatalogoStore } from '../stores/catalogo'

const admin = useAdminStore()
const catalogo = useCatalogoStore()

const reglaId = ref<number | undefined>(undefined)
const origen = ref('') // "p:<id>" producto | "c:<id>" categoría
const sugeridoId = ref<number | null>(null)
const mensaje = ref('')
const prioridad = ref(10)
const exclusiones = ref<number[]>([])

const simples = computed(() => admin.productos.filter((p) => p.tipo === 'simple'))

onMounted(() => admin.cargarReglasUpsell())

function limpiar(): void {
  reglaId.value = undefined
  origen.value = ''
  sugeridoId.value = null
  mensaje.value = ''
  prioridad.value = 10
  exclusiones.value = []
}

function editar(r: ReglaUpsell): void {
  reglaId.value = r.id
  origen.value = r.producto_origen ? `p:${r.producto_origen.id}` : `c:${r.categoria_origen?.id}`
  sugeridoId.value = r.producto_sugerido?.id ?? null
  mensaje.value = r.mensaje_corto
  prioridad.value = r.prioridad
  exclusiones.value = [...r.exclusion_ids]
}

async function guardar(): Promise<void> {
  if (!origen.value || !sugeridoId.value || !mensaje.value.trim()) return
  const [tipo, id] = origen.value.split(':')
  try {
    await admin.guardarReglaUpsell({
      id: reglaId.value,
      producto_origen_id: tipo === 'p' ? Number(id) : null,
      categoria_origen_id: tipo === 'c' ? Number(id) : null,
      producto_sugerido_id: sugeridoId.value,
      mensaje_corto: mensaje.value.trim(),
      prioridad: prioridad.value,
      exclusion_ids: exclusiones.value,
    })
    limpiar()
  } catch {
    // Error visible en admin.error
  }
}

async function alternar(r: ReglaUpsell): Promise<void> {
  await admin.guardarReglaUpsell({ id: r.id, activo: !r.activo }).catch(() => {})
}

async function eliminar(r: ReglaUpsell): Promise<void> {
  await admin.eliminarReglaUpsell(r.id).catch(() => {})
}
</script>

<template>
  <div class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3" data-tour="reglas-upsell">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h3 class="inline-flex items-center gap-1.5 text-sm font-bold text-birria-dorado">
        <Sparkles class="h-4 w-4 shrink-0" />
        <span>Venta sugerida en WhatsApp</span>
      </h3>
      <p v-if="admin.conversionUpsell" class="text-xs text-stone-400">
        Últimos 30 días: {{ admin.conversionUpsell.aceptadas }} de {{ admin.conversionUpsell.ofrecidas }} aceptadas
        ({{ admin.conversionUpsell.tasa_pct }}%) · {{ admin.conversionUpsell.en_orden }} en pedido
      </p>
    </div>

    <ul class="divide-y divide-stone-800">
      <li v-for="r in admin.reglasUpsell" :key="r.id" class="flex flex-wrap items-center gap-2 py-2 text-xs text-stone-200">
        <span class="flex-1" :class="{ 'opacity-50': !r.activo }">
          <strong>{{ r.producto_origen?.nombre ?? `Categoría ${r.categoria_origen?.nombre}` }}</strong>
          → {{ r.producto_sugerido?.nombre }}
          <span class="text-stone-500">(prioridad {{ r.prioridad }})</span>
        </span>
        <button type="button" class="min-h-10 rounded-xl border border-stone-700 px-3 font-bold cursor-pointer" @click="alternar(r)">
          {{ r.activo ? 'Pausar' : 'Activar' }}
        </button>
        <button type="button" aria-label="Editar sugerencia" class="min-h-10 rounded-xl border border-stone-700 px-3 cursor-pointer" @click="editar(r)">
          <Pencil class="h-4 w-4" />
        </button>
        <button type="button" aria-label="Eliminar sugerencia" class="min-h-10 rounded-xl border border-red-800 px-3 text-red-300 cursor-pointer" @click="eliminar(r)">
          <Trash2 class="h-4 w-4" />
        </button>
      </li>
    </ul>

    <form class="grid gap-2 sm:grid-cols-2" @submit.prevent="guardar">
      <select v-model="origen" name="upsell_origen" required class="min-h-11 rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100">
        <option value="">Si el pedido lleva...</option>
        <optgroup label="Categorías">
          <option v-for="c in catalogo.categorias" :key="c.id" :value="`c:${c.id}`">{{ c.nombre }}</option>
        </optgroup>
        <optgroup label="Productos">
          <option v-for="p in admin.productos" :key="p.id" :value="`p:${p.id}`">{{ p.nombre }}</option>
        </optgroup>
      </select>
      <select v-model="sugeridoId" name="upsell_sugerido" required class="min-h-11 rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100">
        <option :value="null">Ofrecer...</option>
        <option v-for="p in simples" :key="p.id" :value="p.id">{{ p.nombre }}</option>
      </select>
      <input v-model="mensaje" name="upsell_mensaje" required maxlength="200" placeholder="Mensaje corto para el cliente" class="min-h-11 rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
      <input v-model.number="prioridad" name="upsell_prioridad" required type="number" min="0" max="999" aria-label="Prioridad (menor va primero)" class="min-h-11 rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
      <label class="space-y-1 text-[11px] font-semibold text-stone-400 sm:col-span-2">
        No ofrecer si el pedido ya incluye (opcional)
        <select v-model="exclusiones" name="upsell_exclusiones" multiple class="h-28 w-full rounded-xl border border-stone-700 bg-stone-950 p-2 text-sm text-stone-100">
          <option v-for="p in admin.productos" :key="p.id" :value="p.id">{{ p.nombre }}</option>
        </select>
      </label>
      <div class="flex gap-2 sm:col-span-2">
        <button type="submit" :disabled="admin.loading" class="min-h-11 flex-1 rounded-xl bg-birria-guinda text-xs font-bold text-amber-100 cursor-pointer">
          {{ reglaId ? 'Guardar cambios' : 'Agregar sugerencia' }}
        </button>
        <button v-if="reglaId" type="button" class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs font-bold text-stone-300 cursor-pointer" @click="limpiar">
          Cancelar
        </button>
      </div>
    </form>
  </div>
</template>
