<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
  AlertTriangle,
  Bot,
  CheckCircle2,
  Clock,
  ExternalLink,
  MessageSquare,
  RefreshCw,
  Send,
  UserCheck,
  WifiOff,
  X,
} from '@lucide/vue'
import { useSystemStore } from '../stores/system'
import {
  RESPUESTAS_RAPIDAS_HANDOFF,
  useWhatsappHandoffStore,
  type WhatsappConversacion,
} from '../stores/whatsappHandoff'

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  (e: 'close'): void
}>()

const system = useSystemStore()
const store = useWhatsappHandoffStore()

const borrador = ref('')

const offline = computed(() => !system.isOnline)

watch(
  () => props.open,
  async (isOpen) => {
    if (isOpen) {
      await store.cargarConversaciones(store.filtroEstado)
      if (store.conversacionActivaId !== null) {
        await store.seleccionarConversacion(store.conversacionActivaId)
      } else if (store.conversaciones[0]) {
        await store.seleccionarConversacion(store.conversaciones[0].id)
      }
    }
  },
)

function motivoLabel(motivo: WhatsappConversacion['motivo_handoff']): string {
  switch (motivo) {
    case 'queja_reclamo':
      return 'Queja / Reclamo'
    case 'pago_problema':
      return 'Problema de pago'
    case 'no_entendido_repetido':
      return 'Bot no entendió (3x)'
    case 'manual':
      return 'Manual'
    default:
      return 'Solicitud cliente'
  }
}

function formatHora(iso: string | null): string {
  if (!iso) return ''
  try {
    return new Date(iso).toLocaleTimeString('es-MX', {
      hour: '2-digit',
      minute: '2-digit',
    })
  } catch {
    return ''
  }
}

async function cambiarFiltro(estado: 'activas' | 'resueltas'): Promise<void> {
  await store.cargarConversaciones(estado)
  if (store.conversaciones[0]) {
    await store.seleccionarConversacion(store.conversaciones[0].id)
  }
}

async function enviar(): Promise<void> {
  const conv = store.conversacionActiva
  if (!conv || !borrador.value.trim() || offline.value) return
  const ok = await store.enviarMensaje(conv.id, borrador.value)
  if (ok) {
    borrador.value = ''
  }
}

function usarRespuestaRapida(texto: string): void {
  borrador.value = texto
}

async function tomar(): Promise<void> {
  const conv = store.conversacionActiva
  if (!conv || offline.value) return
  await store.tomarConversacion(conv.id)
}

async function devolverAlBot(): Promise<void> {
  const conv = store.conversacionActiva
  if (!conv || offline.value) return
  await store.resolverConversacion(conv.id, true)
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex justify-end bg-black/65 backdrop-blur-xs"
      @click.self="emit('close')"
    >
    <aside
      class="flex h-full w-full max-w-4xl flex-col border-l border-stone-800 bg-stone-950 text-stone-100 shadow-2xl"
      role="dialog"
      aria-label="Atención humana WhatsApp"
    >
      <!-- Header -->
      <header class="flex items-center justify-between gap-3 border-b border-stone-800 px-4 py-3">
        <div class="flex items-center gap-2.5">
          <MessageSquare class="h-5 w-5 text-birria-dorado" />
          <div>
            <h2 class="text-sm font-bold text-stone-100">Atención Humana WhatsApp</h2>
            <p class="text-[11px] text-stone-400">
              Mientras un chat está activo aquí, el bot permanece en silencio.
            </p>
          </div>
        </div>
        <div class="flex items-center gap-2">
          <button
            type="button"
            :disabled="offline || store.cargandoLista"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-900 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-800 cursor-pointer disabled:opacity-50"
            @click="store.cargarConversaciones(store.filtroEstado)"
          >
            <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': store.cargandoLista }" />
            <span>Actualizar</span>
          </button>
          <button
            type="button"
            class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-xl border border-stone-700 bg-stone-900 text-stone-300 hover:bg-stone-800 cursor-pointer"
            aria-label="Cerrar panel de atención WhatsApp"
            @click="emit('close')"
          >
            <X class="h-4 w-4" />
          </button>
        </div>
      </header>

      <!-- Aviso Offline -->
      <div
        v-if="offline"
        class="flex items-center gap-2 border-b border-amber-800/60 bg-amber-950/60 px-4 py-2.5 text-xs text-amber-200"
      >
        <WifiOff class="h-4 w-4 shrink-0 text-amber-300" />
        <span>
          Modo sin conexión: las acciones de atención humana WhatsApp están deshabilitadas hasta recuperar internet.
        </span>
      </div>

      <!-- Error global / Ventana 24h expirada -->
      <div
        v-if="store.error"
        class="flex flex-wrap items-center justify-between gap-2 border-b border-red-800/60 bg-red-950/60 px-4 py-2.5 text-xs text-red-200"
      >
        <div class="flex items-center gap-2">
          <AlertTriangle class="h-4 w-4 shrink-0 text-red-300" />
          <span>{{ store.error }}</span>
        </div>
        <a
          v-if="store.ventanaExpiradaUrl"
          :href="store.ventanaExpiradaUrl"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex items-center gap-1 rounded-lg bg-emerald-700 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-emerald-600"
        >
          <ExternalLink class="h-3.5 w-3.5" />
          <span>Abrir en WhatsApp (wa.me)</span>
        </a>
      </div>

      <!-- Cuerpo 2 columnas -->
      <div class="grid min-h-0 flex-1 grid-cols-1 md:grid-cols-12">
        <!-- Lista de conversaciones -->
        <section class="flex min-h-0 flex-col border-b border-stone-800 md:col-span-5 md:border-b-0 md:border-r">
          <div class="flex gap-1 border-b border-stone-800 p-2">
            <button
              type="button"
              class="min-h-10 flex-1 rounded-xl px-3 text-xs font-bold cursor-pointer transition"
              :class="
                store.filtroEstado === 'activas'
                  ? 'bg-birria-guinda text-amber-100'
                  : 'bg-stone-900 text-stone-400 hover:text-stone-200'
              "
              @click="cambiarFiltro('activas')"
            >
              Activas ({{ store.handoffsPendientes }})
            </button>
            <button
              type="button"
              class="min-h-10 flex-1 rounded-xl px-3 text-xs font-bold cursor-pointer transition"
              :class="
                store.filtroEstado === 'resueltas'
                  ? 'bg-birria-guinda text-amber-100'
                  : 'bg-stone-900 text-stone-400 hover:text-stone-200'
              "
              @click="cambiarFiltro('resueltas')"
            >
              Resueltas
            </button>
          </div>

          <div class="flex-1 overflow-y-auto divide-y divide-stone-800/80">
            <p
              v-if="store.conversaciones.length === 0"
              class="p-6 text-center text-xs text-stone-400"
            >
              No hay conversaciones {{ store.filtroEstado === 'activas' ? 'activas' : 'resueltas' }}.
            </p>

            <button
              v-for="conv in store.conversaciones"
              :key="conv.id"
              type="button"
              class="w-full p-3 text-left transition cursor-pointer hover:bg-stone-900/90"
              :class="
                store.conversacionActivaId === conv.id
                  ? 'bg-stone-900 border-l-4 border-l-birria-dorado'
                  : ''
              "
              @click="store.seleccionarConversacion(conv.id)"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="truncate text-xs font-bold text-stone-100">
                    {{ conv.nombre_perfil || conv.wa_id }}
                  </p>
                  <p class="text-[11px] text-stone-400">{{ conv.wa_id }}</p>
                </div>
                <span class="shrink-0 text-[10px] text-stone-400 tabular-nums">
                  {{ formatHora(conv.ultimo_mensaje_entrante_en) }}
                </span>
              </div>

              <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                <span
                  v-if="conv.prioridad >= 2"
                  class="inline-flex items-center gap-1 rounded-full border border-red-600/60 bg-red-950/80 px-2 py-0.5 text-[10px] font-bold uppercase text-red-200"
                >
                  <AlertTriangle class="h-3 w-3" />
                  Urgente
                </span>
                <span
                  class="rounded-full border border-stone-700 bg-stone-800 px-2 py-0.5 text-[10px] font-semibold text-stone-300"
                >
                  {{ motivoLabel(conv.motivo_handoff) }}
                </span>
                <span
                  v-if="conv.estado === 'en_atencion'"
                  class="rounded-full border border-emerald-700/60 bg-emerald-950/70 px-2 py-0.5 text-[10px] font-semibold text-emerald-300"
                >
                  En atención{{ conv.asignado_a ? ` · ${conv.asignado_a.nombre}` : '' }}
                </span>
                <span
                  v-else-if="conv.estado === 'abierta_handoff'"
                  class="rounded-full border border-amber-700/60 bg-amber-950/70 px-2 py-0.5 text-[10px] font-semibold text-amber-200"
                >
                  Sin asignar
                </span>
              </div>

              <p
                v-if="conv.ultimo_mensaje"
                class="mt-1.5 line-clamp-2 text-[11px] text-stone-400"
              >
                {{ conv.ultimo_mensaje.contenido }}
              </p>
            </button>
          </div>
        </section>

        <!-- Detalle del chat -->
        <section class="flex min-h-0 flex-col md:col-span-7">
          <div
            v-if="!store.conversacionActiva"
            class="flex flex-1 flex-col items-center justify-center gap-2 p-6 text-center text-xs text-stone-400"
          >
            <MessageSquare class="h-8 w-8 text-stone-600" />
            <p>Selecciona una conversación para ver el historial y responder.</p>
          </div>

          <template v-else>
            <!-- Cabecera conversación activa -->
            <div class="space-y-2 border-b border-stone-800 bg-stone-900/60 p-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <h3 class="text-xs font-bold text-stone-100">
                    {{ store.conversacionActiva.nombre_perfil || store.conversacionActiva.wa_id }}
                    <span class="font-normal text-stone-400">
                      · {{ store.conversacionActiva.wa_id }}
                    </span>
                  </h3>
                  <p
                    v-if="store.conversacionActiva.resumen_contexto"
                    class="mt-0.5 text-[11px] text-amber-200/90"
                  >
                    {{ store.conversacionActiva.resumen_contexto }}
                  </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                  <button
                    v-if="store.conversacionActiva.estado === 'abierta_handoff'"
                    type="button"
                    :disabled="offline || store.enviando"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-birria-guinda px-3 text-xs font-bold text-amber-100 hover:bg-birria-guinda/90 cursor-pointer disabled:opacity-50"
                    @click="tomar"
                  >
                    <UserCheck class="h-3.5 w-3.5" />
                    <span>Tomar chat</span>
                  </button>

                  <button
                    v-if="store.conversacionActiva.estado !== 'resuelta'"
                    type="button"
                    :disabled="offline || store.enviando"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-emerald-700/60 bg-emerald-950/70 px-3 text-xs font-bold text-emerald-200 hover:bg-emerald-900/70 cursor-pointer disabled:opacity-50"
                    @click="devolverAlBot"
                  >
                    <Bot class="h-3.5 w-3.5" />
                    <span>Devolver al bot</span>
                  </button>
                </div>
              </div>

              <!-- Indicador ventana 24h Meta Cloud API -->
              <div
                class="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-1.5 text-[11px]"
                :class="
                  store.conversacionActiva.ventana_24h_activa
                    ? 'border border-emerald-800/60 bg-emerald-950/40 text-emerald-200'
                    : 'border border-amber-700/70 bg-amber-950/50 text-amber-200'
                "
              >
                <span class="inline-flex items-center gap-1.5">
                  <CheckCircle2
                    v-if="store.conversacionActiva.ventana_24h_activa"
                    class="h-3.5 w-3.5 text-emerald-400"
                  />
                  <Clock v-else class="h-3.5 w-3.5 text-amber-300" />
                  <template v-if="store.conversacionActiva.ventana_24h_activa">
                    Ventana Meta 24h activa — puedes responder desde aquí.
                  </template>
                  <template v-else>
                    Ventana Meta 24h expirada — continúa desde WhatsApp directo.
                  </template>
                </span>
                <a
                  :href="store.conversacionActiva.wa_me_url"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="inline-flex items-center gap-1 font-bold underline hover:text-white"
                >
                  <ExternalLink class="h-3 w-3" />
                  <span>wa.me/{{ store.conversacionActiva.wa_id }}</span>
                </a>
              </div>
            </div>

            <!-- Historial de mensajes -->
            <div class="flex-1 space-y-2.5 overflow-y-auto p-3">
              <p v-if="store.cargandoMensajes" class="text-center text-xs text-stone-400">
                Cargando mensajes...
              </p>

              <div
                v-for="msg in store.mensajesActivos"
                :key="msg.id"
                class="flex"
                :class="
                  msg.tipo === 'system'
                    ? 'justify-center'
                    : msg.direccion === 'entrante'
                      ? 'justify-start'
                      : 'justify-end'
                "
              >
                <div
                  v-if="msg.tipo === 'system'"
                  class="rounded-full border border-stone-800 bg-stone-900 px-3 py-1 text-[10px] text-stone-400"
                >
                  {{ msg.contenido }} · {{ formatHora(msg.creado_en) }}
                </div>

                <div
                  v-else
                  class="max-w-[85%] rounded-2xl px-3 py-2 text-xs shadow-xs"
                  :class="
                    msg.direccion === 'entrante'
                      ? 'border border-stone-800 bg-stone-900 text-stone-100'
                      : msg.direccion === 'saliente_humano'
                        ? 'bg-birria-guinda text-amber-50'
                        : 'border border-stone-700 bg-stone-800 text-stone-200'
                  "
                >
                  <p class="whitespace-pre-wrap break-words">{{ msg.contenido }}</p>
                  <p class="mt-1 text-right text-[10px] opacity-75 tabular-nums">
                    <span v-if="msg.direccion === 'saliente_humano' && msg.usuario">
                      {{ msg.usuario.nombre }} ·
                    </span>
                    <span v-else-if="msg.direccion === 'saliente_bot'">Bot · </span>
                    {{ formatHora(msg.creado_en) }}
                  </p>
                </div>
              </div>
            </div>

            <!-- Respuestas rápidas + Composer -->
            <div
              v-if="store.conversacionActiva.estado !== 'resuelta'"
              class="space-y-2 border-t border-stone-800 bg-stone-900/70 p-3"
            >
              <div class="flex flex-wrap gap-1.5">
                <button
                  v-for="(rapida, idx) in RESPUESTAS_RAPIDAS_HANDOFF"
                  :key="idx"
                  type="button"
                  :disabled="offline || !store.conversacionActiva.ventana_24h_activa"
                  class="rounded-lg border border-stone-700 bg-stone-950 px-2.5 py-1 text-[11px] text-stone-300 hover:border-birria-dorado/60 hover:text-amber-100 cursor-pointer disabled:opacity-40"
                  @click="usarRespuestaRapida(rapida)"
                >
                  {{ rapida.slice(0, 38) }}{{ rapida.length > 38 ? '…' : '' }}
                </button>
              </div>

              <form class="flex items-end gap-2" @submit.prevent="enviar">
                <textarea
                  v-model="borrador"
                  rows="2"
                  :disabled="offline || store.enviando || !store.conversacionActiva.ventana_24h_activa"
                  placeholder="Escribe tu respuesta para el cliente..."
                  class="min-h-11 flex-1 resize-none rounded-xl border border-stone-700 bg-stone-950 px-3 py-2 text-xs text-stone-100 placeholder:text-stone-500 focus:border-birria-dorado focus:outline-none disabled:opacity-50"
                />
                <button
                  type="submit"
                  :disabled="
                    offline ||
                    store.enviando ||
                    !borrador.trim() ||
                    !store.conversacionActiva.ventana_24h_activa
                  "
                  class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-birria-guinda px-4 text-xs font-bold text-amber-100 hover:bg-birria-guinda/90 cursor-pointer disabled:opacity-50"
                >
                  <Send class="h-4 w-4" />
                  <span>Enviar</span>
                </button>
              </form>
            </div>
          </template>
        </section>
      </div>
    </aside>
    </div>
  </Teleport>
</template>
