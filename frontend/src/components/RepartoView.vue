<script setup lang="ts">
import { computed, onMounted, onUnmounted } from 'vue'
import {
  Bike,
  CheckCircle2,
  Clock,
  ExternalLink,
  MapPin,
  MessageCircle,
  Navigation,
  Package,
  Phone,
  RefreshCw,
  UserCheck,
} from '@lucide/vue'
import { useAuthStore } from '../stores/auth'
import { useRepartoStore, type RepartoOrden } from '../stores/reparto'

const auth = useAuthStore()
const reparto = useRepartoStore()

let pollInterval: ReturnType<typeof setInterval> | null = null

const puedeActualizar = computed(() => auth.hasPermission('pos.reparto.actualizar') || auth.hasPermission('pos.ordenes.crear'))

const pendientesCount = computed(
  () => reparto.ordenes.filter((o) => o.estado_operativo === 'lista' || o.estado_operativo === 'en_reparto').length,
)

function buildMapsUrl(orden: RepartoOrden): string | null {
  if (orden.maps_url) return orden.maps_url
  if (orden.direccion_entrega) {
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(orden.direccion_entrega)}`
  }
  return null
}

function cleanPhone(tel: string | null): string {
  if (!tel) return ''
  return tel.replace(/\D/g, '')
}

function tomadoPorOtro(orden: RepartoOrden): boolean {
  if (!orden.reparto || !auth.usuario) return false
  return orden.reparto.repartidor_id !== auth.usuario.id
}

function estadoLabel(estado: RepartoOrden['estado_operativo']): string {
  switch (estado) {
    case 'lista':
      return 'Listo para salir'
    case 'en_reparto':
      return 'En reparto'
    case 'en_cocina':
      return 'En cocina'
    case 'entregada':
      return 'Entregado'
  }
}

function estadoClass(estado: RepartoOrden['estado_operativo']): string {
  switch (estado) {
    case 'lista':
      return 'border-amber-500/40 bg-amber-950/60 text-amber-200'
    case 'en_reparto':
      return 'border-sky-500/40 bg-sky-950/60 text-sky-200'
    case 'en_cocina':
      return 'border-stone-700 bg-stone-800/80 text-stone-300'
    case 'entregada':
      return 'border-emerald-500/40 bg-emerald-950/60 text-emerald-200'
  }
}

onMounted(() => {
  void reparto.cargarOrdenes()
  pollInterval = setInterval(() => {
    void reparto.cargarOrdenes()
  }, 15000)
})

onUnmounted(() => {
  if (pollInterval !== null) {
    clearInterval(pollInterval)
    pollInterval = null
  }
})
</script>

<template>
  <section class="w-full max-w-3xl space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <div class="flex items-center gap-2.5">
        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-birria-guinda/80 text-amber-200">
          <Bike class="h-5 w-5" />
        </div>
        <div>
          <h2 class="text-base font-bold text-stone-100">
            Entregas a Domicilio
            <span v-if="pendientesCount > 0" class="ml-1.5 rounded-full bg-amber-400 px-2 py-0.5 text-xs font-extrabold text-stone-950">
              {{ pendientesCount }}
            </span>
          </h2>
          <p class="text-xs text-stone-400">Pedidos pagados listos o en ruta para entrega.</p>
        </div>
      </div>

      <button
        type="button"
        :disabled="reparto.loading"
        class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-950 px-3.5 text-xs font-bold text-stone-200 hover:border-birria-ambar cursor-pointer disabled:opacity-50"
        @click="reparto.cargarOrdenes()"
      >
        <RefreshCw class="h-4 w-4" :class="reparto.loading ? 'animate-spin' : ''" />
        <span>Actualizar</span>
      </button>
    </div>

    <p v-if="reparto.error" class="rounded-xl border border-red-500/40 bg-red-950/60 px-4 py-3 text-xs font-semibold text-red-200">
      {{ reparto.error }}
    </p>

    <div v-if="!reparto.loading && reparto.ordenes.length === 0" class="rounded-2xl border border-stone-800 bg-stone-900/70 p-8 text-center">
      <Bike class="mx-auto mb-2 h-8 w-8 text-stone-500" />
      <p class="text-sm font-semibold text-stone-300">No hay entregas a domicilio activas por el momento.</p>
      <p class="mt-1 text-xs text-stone-500">Cuando cocina marque un pedido como listo, aparecerá aquí automáticamente.</p>
    </div>

    <div class="space-y-3">
      <article
        v-for="orden in reparto.ordenes"
        :key="orden.id"
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3 shadow-lg"
      >
        <!-- Encabezado: Folio, Estado y Pagado -->
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <span class="text-base font-extrabold tracking-tight text-birria-dorado">{{ orden.folio }}</span>
            <span class="rounded-lg border px-2 py-0.5 text-[11px] font-bold" :class="estadoClass(orden.estado_operativo)">
              {{ estadoLabel(orden.estado_operativo) }}
            </span>
          </div>
          <span class="inline-flex items-center gap-1 rounded-lg border border-emerald-500/30 bg-emerald-950/60 px-2.5 py-1 text-[11px] font-bold text-emerald-200">
            <CheckCircle2 class="h-3.5 w-3.5" />
            <span>Pagado</span>
          </span>
        </div>

        <!-- Cliente y Contacto -->
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-stone-800 bg-stone-950/80 p-3">
          <div>
            <p class="text-sm font-bold text-stone-100">{{ orden.cliente }}</p>
            <p v-if="orden.telefono" class="text-xs text-stone-400">{{ orden.telefono }}</p>
          </div>
          <div v-if="cleanPhone(orden.telefono)" class="flex items-center gap-2">
            <a
              :href="`tel:+${cleanPhone(orden.telefono)}`"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-900 px-3 text-xs font-bold text-stone-100 hover:border-birria-ambar"
            >
              <Phone class="h-4 w-4 text-amber-300" />
              <span>Llamar</span>
            </a>
            <a
              :href="`https://wa.me/${cleanPhone(orden.telefono)}`"
              target="_blank"
              rel="noopener"
              class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-emerald-600/40 bg-emerald-950/60 px-3 text-xs font-bold text-emerald-200 hover:bg-emerald-900/60"
            >
              <MessageCircle class="h-4 w-4" />
              <span>WhatsApp</span>
            </a>
          </div>
        </div>

        <!-- Dirección, Referencias y Botón Maps -->
        <div class="rounded-xl border border-stone-800 bg-stone-950/80 p-3 space-y-2">
          <div class="flex items-start gap-2">
            <MapPin class="mt-0.5 h-4 w-4 shrink-0 text-amber-400" />
            <div class="min-w-0 flex-1 space-y-1">
              <p class="text-sm font-semibold text-stone-100">
                {{ orden.direccion_entrega || 'Dirección pendiente de confirmar' }}
              </p>
              <p v-if="orden.referencias_domicilio" class="text-xs text-amber-200/90">
                Ref: {{ orden.referencias_domicilio }}
              </p>
              <p v-if="orden.distancia_km" class="text-[11px] text-stone-400">
                Distancia aprox.: {{ orden.distancia_km }} km
              </p>
            </div>
          </div>

          <a
            v-if="buildMapsUrl(orden)"
            :href="buildMapsUrl(orden)!"
            target="_blank"
            rel="noopener"
            class="flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-sky-500/40 bg-sky-950/70 px-4 text-sm font-bold text-sky-100 hover:bg-sky-900/70"
          >
            <Navigation class="h-4 w-4" />
            <span>Abrir en Maps</span>
            <ExternalLink class="h-3.5 w-3.5 opacity-80" />
          </a>
        </div>

        <!-- Productos y Notas -->
        <div class="rounded-xl border border-stone-800 bg-stone-950/60 p-3 space-y-1.5">
          <p class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-stone-400">
            <Package class="h-3.5 w-3.5" />
            <span>Productos del pedido</span>
          </p>
          <ul class="space-y-1 text-xs text-stone-200">
            <li v-for="prod in orden.productos" :key="prod.id" class="space-y-0.5">
              <p class="font-semibold">{{ prod.cantidad }}x {{ prod.nombre_snapshot }}</p>
              <p v-if="prod.componentes.length" class="pl-3 text-[11px] text-stone-400">
                {{ prod.componentes.map((c) => `${c.cantidad}x ${c.nombre_snapshot}`).join(', ') }}
              </p>
              <p v-if="prod.modificadores.length" class="pl-3 text-[11px] text-amber-200/80">
                + {{ prod.modificadores.map((m) => m.nombre_snapshot).join(', ') }}
              </p>
              <p v-if="prod.notas" class="pl-3 text-[11px] italic text-amber-300">Nota: {{ prod.notas }}</p>
            </li>
          </ul>
          <p v-if="orden.notas" class="mt-2 rounded-lg bg-amber-950/40 px-2.5 py-1.5 text-xs text-amber-200">
            Nota orden: {{ orden.notas }}
          </p>
        </div>

        <!-- Asignación de Repartidor -->
        <div v-if="orden.reparto" class="flex items-center gap-2 rounded-xl border border-stone-800 bg-stone-950 px-3 py-2 text-xs">
          <UserCheck class="h-4 w-4 shrink-0" :class="tomadoPorOtro(orden) ? 'text-amber-300' : 'text-emerald-300'" />
          <span class="text-stone-300">
            {{
              tomadoPorOtro(orden)
                ? `Tomado por ${orden.reparto.repartidor_nombre ?? 'otro compañero'}`
                : 'Asignado a ti'
            }}
          </span>
        </div>

        <!-- Acciones principales -->
        <div v-if="puedeActualizar" class="pt-1">
          <button
            v-if="orden.estado_operativo === 'lista' && !tomadoPorOtro(orden)"
            type="button"
            :disabled="reparto.actualizandoId === orden.id"
            class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-birria-guinda px-4 text-sm font-extrabold text-amber-100 shadow hover:bg-birria-guinda/90 cursor-pointer disabled:opacity-50"
            @click="reparto.tomarEntrega(orden.id)"
          >
            <Bike class="h-5 w-5" />
            <span>{{ reparto.actualizandoId === orden.id ? 'Asignando...' : 'Tomar y salir a entregar' }}</span>
          </button>

          <button
            v-else-if="orden.estado_operativo === 'en_reparto' && (!tomadoPorOtro(orden) || auth.hasPermission('pos.ordenes.crear'))"
            type="button"
            :disabled="reparto.actualizandoId === orden.id"
            class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 text-sm font-extrabold text-white shadow hover:bg-emerald-600 cursor-pointer disabled:opacity-50"
            @click="reparto.marcarEntregada(orden.id)"
          >
            <CheckCircle2 class="h-5 w-5" />
            <span>{{ reparto.actualizandoId === orden.id ? 'Guardando...' : 'Marcar Entregada' }}</span>
          </button>

          <div
            v-else-if="orden.estado_operativo === 'en_cocina'"
            class="flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-stone-800 bg-stone-950 text-xs font-semibold text-stone-400"
          >
            <Clock class="h-4 w-4" />
            <span>Esperando a que cocina termine de preparar</span>
          </div>
        </div>
      </article>
    </div>
  </section>
</template>
