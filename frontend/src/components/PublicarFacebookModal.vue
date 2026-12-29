<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
  AlertTriangle,
  CalendarClock,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  ExternalLink,
  History,
  Image as ImageIcon,
  Send,
  Share2,
  ShieldCheck,
  X,
} from '@lucide/vue'
import {
  DISCLAIMER_META,
  armarMensajeProducto,
  esUrlHttpsValida,
  obtenerEstadoFacebook,
  obtenerPublicacionesFacebook,
  publicarEnFacebook,
  resolverImagenAbsolutaHttps,
  validarVentanaProgramacion,
  type EstadoPublicacionFacebook,
  type FacebookEstado,
  type PublicacionFacebookHistorial,
  type PublicarFacebookResultado,
} from '../services/facebook'
import type { AdminProducto } from '../stores/admin'
import { useAuthStore } from '../stores/auth'

const props = defineProps<{
  abierto: boolean
  productos: AdminProducto[]
  productoInicial?: AdminProducto | null
}>()

const emit = defineEmits<{
  cerrar: []
  publicado: [resultado: PublicarFacebookResultado]
}>()

const auth = useAuthStore()

const estado = ref<FacebookEstado | null>(null)
const cargandoEstado = ref(false)
const enviando = ref(false)
const error = ref<string | null>(null)
const resultado = ref<PublicarFacebookResultado | null>(null)

const productoSeleccionadoId = ref<number | ''>('')
const mensaje = ref('')
const imagenUrl = ref('')
const programarActivo = ref(false)
const programarFechaLocal = ref('')

const historialAbierto = ref(false)
const cargandoHistorial = ref(false)
const historial = ref<PublicacionFacebookHistorial[]>([])
const errorHistorial = ref<string | null>(null)

const imagenUrlValida = computed(() => {
  const val = imagenUrl.value.trim()
  return val === '' || esUrlHttpsValida(val)
})

const programarIso = computed<string | null>(() => {
  if (!programarActivo.value || !programarFechaLocal.value) return null
  const fecha = new Date(programarFechaLocal.value)
  if (Number.isNaN(fecha.getTime())) return null
  return fecha.toISOString()
})

const errorProgramacion = computed<string | null>(() => {
  if (!programarActivo.value) return null
  if (!programarFechaLocal.value) {
    return 'Selecciona la fecha y hora para programar la publicación.'
  }
  const iso = programarIso.value
  if (!iso) {
    return 'Selecciona una fecha y hora válida para programar.'
  }
  return validarVentanaProgramacion(iso)
})

const puedeEnviar = computed(() => {
  if (enviando.value || cargandoEstado.value) return false
  if (!estado.value?.configurado) return false
  if (mensaje.value.trim().length < 3) return false
  if (!imagenUrlValida.value) return false
  if (errorProgramacion.value !== null) return false
  return true
})

const etiquetaBotonEnviar = computed(() => {
  if (enviando.value) {
    return programarActivo.value ? 'Programando...' : 'Publicando...'
  }
  return programarActivo.value ? 'Programar en Facebook' : 'Publicar en Facebook'
})

const mensajeExito = computed(() => {
  if (resultado.value?.estado === 'programada') {
    return 'Publicación programada correctamente en Facebook.'
  }
  if (resultado.value?.estado === 'pendiente' || resultado.value?.encolado) {
    return 'Publicación enviada a la cola de procesamiento.'
  }
  return 'Publicación enviada correctamente a Facebook.'
})

function precargarProducto(prod: AdminProducto | null | undefined): void {
  if (!prod) return
  productoSeleccionadoId.value = prod.id
  mensaje.value = armarMensajeProducto(prod)
  const rawImg = prod.imagen_principal?.url ?? prod.imagenes?.[0]?.url ?? null
  imagenUrl.value = resolverImagenAbsolutaHttps(rawImg)
}

function onElegirProducto(): void {
  if (productoSeleccionadoId.value === '') return
  const encontrado = props.productos.find((p) => p.id === Number(productoSeleccionadoId.value))
  precargarProducto(encontrado)
}

function insertarDisclaimerMeta(): void {
  if (mensaje.value.includes(DISCLAIMER_META)) return
  const base = mensaje.value.trim()
  mensaje.value = base ? `${base}\n\n${DISCLAIMER_META}` : DISCLAIMER_META
}

function formatearFecha(iso: string | null): string {
  if (!iso) return '—'
  const fecha = new Date(iso)
  if (Number.isNaN(fecha.getTime())) return iso
  return fecha.toLocaleString('es-MX', {
    day: '2-digit',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function claseBadgeEstado(est: EstadoPublicacionFacebook): string {
  switch (est) {
    case 'publicada':
      return 'border-emerald-600/50 bg-emerald-950/60 text-emerald-200'
    case 'programada':
      return 'border-sky-600/50 bg-sky-950/60 text-sky-200'
    case 'error':
      return 'border-red-600/50 bg-red-950/60 text-red-200'
    default:
      return 'border-amber-600/50 bg-amber-950/60 text-amber-200'
  }
}

async function cargarEstado(): Promise<void> {
  if (!auth.token) return
  cargandoEstado.value = true
  error.value = null
  try {
    estado.value = await obtenerEstadoFacebook(auth.token)
  } catch (err) {
    error.value = err instanceof Error ? err.message : 'No fue posible consultar el estado de Facebook.'
  } finally {
    cargandoEstado.value = false
  }
}

async function cargarHistorial(): Promise<void> {
  if (!auth.token) return
  cargandoHistorial.value = true
  errorHistorial.value = null
  try {
    historial.value = await obtenerPublicacionesFacebook(auth.token)
  } catch (err) {
    errorHistorial.value = err instanceof Error ? err.message : 'No fue posible cargar el historial.'
  } finally {
    cargandoHistorial.value = false
  }
}

async function toggleHistorial(): Promise<void> {
  historialAbierto.value = !historialAbierto.value
  if (historialAbierto.value) {
    await cargarHistorial()
  }
}

watch(
  () => [props.abierto, props.productoInicial] as const,
  ([isOpen, prod]) => {
    if (!isOpen) return
    error.value = null
    resultado.value = null
    programarActivo.value = false
    programarFechaLocal.value = ''
    historialAbierto.value = false
    errorHistorial.value = null
    if (prod) {
      precargarProducto(prod)
    } else {
      productoSeleccionadoId.value = ''
      mensaje.value = ''
      imagenUrl.value = ''
    }
    void cargarEstado()
  },
  { immediate: true },
)

async function submitPublicacion(): Promise<void> {
  if (!auth.token || !puedeEnviar.value) return
  enviando.value = true
  error.value = null
  resultado.value = null
  try {
    const res = await publicarEnFacebook(auth.token, {
      mensaje: mensaje.value,
      imagen_url: imagenUrl.value.trim() || null,
      producto_id: productoSeleccionadoId.value === '' ? null : Number(productoSeleccionadoId.value),
      programar_para: programarIso.value,
    })
    resultado.value = res
    emit('publicado', res)
    if (historialAbierto.value) {
      await cargarHistorial()
    }
  } catch (err) {
    error.value = err instanceof Error ? err.message : 'No se pudo publicar en Facebook.'
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="abierto"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm"
      role="dialog"
      aria-modal="true"
      aria-labelledby="titulo-publicar-facebook"
      @click.self="emit('cerrar')"
    >
      <div class="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-4 shadow-2xl">
        <div class="flex items-start justify-between gap-3 border-b border-stone-800 pb-3">
          <div class="flex items-center gap-2">
            <Share2 class="h-5 w-5 text-sky-400 shrink-0" />
            <div>
              <h3 id="titulo-publicar-facebook" class="text-base font-bold text-birria-dorado">
                Publicar en Facebook
              </h3>
              <p class="text-xs text-stone-400">
                Publica o programa un aviso o promoción directo a la Página oficial de Birriería El Muñeco.
              </p>
            </div>
          </div>
          <button
            type="button"
            aria-label="Cerrar modal de Facebook"
            class="inline-flex items-center gap-1 rounded-lg border border-stone-700 px-2.5 py-1 text-xs text-stone-300 hover:bg-stone-800 cursor-pointer"
            @click="emit('cerrar')"
          >
            <X class="h-3.5 w-3.5" />
            <span>Cerrar</span>
          </button>
        </div>

        <div
          v-if="!cargandoEstado && estado && !estado.configurado"
          role="alert"
          class="flex items-start gap-2.5 rounded-xl border border-amber-500/40 bg-amber-950/50 p-3 text-xs text-amber-100"
        >
          <AlertTriangle class="h-4 w-4 shrink-0 text-amber-400 mt-0.5" />
          <p>
            Configura <code>META_FACEBOOK_PAGE_ID</code> y <code>META_FACEBOOK_PAGE_TOKEN</code> en el servidor para habilitar la publicación directa.
          </p>
        </div>

        <p v-if="error" class="rounded-xl border border-red-700/60 bg-red-950/50 px-3.5 py-2.5 text-xs text-red-200">
          {{ error }}
        </p>

        <div
          v-if="resultado"
          class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-600/50 bg-emerald-950/50 p-3 text-xs text-emerald-100"
        >
          <span class="inline-flex items-center gap-1.5 font-semibold">
            <CheckCircle2 class="h-4 w-4 text-emerald-400 shrink-0" />
            <span>{{ mensajeExito }}</span>
          </span>
          <a
            v-if="resultado.permalink_url"
            :href="resultado.permalink_url"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 font-bold text-stone-950 hover:bg-emerald-500"
          >
            <span>Ver publicación</span>
            <ExternalLink class="h-3.5 w-3.5" />
          </a>
        </div>

        <form class="space-y-4" @submit.prevent="submitPublicacion">
          <div v-if="productos.length > 0" class="space-y-1">
            <label for="fb-producto-select" class="text-xs font-semibold text-stone-300">
              Precargar desde un producto o promoción (opcional)
            </label>
            <select
              id="fb-producto-select"
              v-model="productoSeleccionadoId"
              class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
              @change="onElegirProducto"
            >
              <option value="">Escribir publicación desde cero...</option>
              <option v-for="p in productos" :key="p.id" :value="p.id">
                {{ p.nombre }} — ${{ p.precio_base_mxn }} MXN
              </option>
            </select>
          </div>

          <div class="space-y-1">
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
              <label for="fb-mensaje" class="font-semibold text-stone-300">Texto de la publicación</label>
              <div class="flex items-center gap-2">
                <button
                  type="button"
                  data-testid="btn-insertar-disclaimer-meta"
                  class="inline-flex items-center gap-1 rounded-lg border border-stone-700 bg-stone-950 px-2 py-0.5 text-[11px] font-semibold text-amber-200 hover:bg-stone-800 cursor-pointer"
                  @click="insertarDisclaimerMeta"
                >
                  <ShieldCheck class="h-3 w-3 shrink-0" />
                  <span>Insertar disclaimer Meta</span>
                </button>
                <span class="tabular-nums text-[11px] text-stone-400">{{ mensaje.length }}/2000</span>
              </div>
            </div>
            <textarea
              id="fb-mensaje"
              v-model="mensaje"
              rows="5"
              maxlength="2000"
              required
              placeholder="Ej. ¡Hoy tenemos quesabirrias doradas y consomé bien caliente! Pide por WhatsApp o visítanos."
              class="w-full rounded-xl border border-stone-700 bg-stone-950 p-3 text-sm text-stone-100"
            />
          </div>

          <div class="space-y-1">
            <div class="flex items-center justify-between text-xs">
              <label for="fb-imagen-url" class="inline-flex items-center gap-1 font-semibold text-stone-300">
                <ImageIcon class="h-3.5 w-3.5 text-amber-300" />
                <span>URL pública de imagen (opcional, solo https://)</span>
              </label>
              <button
                v-if="imagenUrl"
                type="button"
                class="text-[11px] text-stone-400 hover:text-red-300 cursor-pointer"
                @click="imagenUrl = ''"
              >
                Quitar imagen
              </button>
            </div>
            <input
              id="fb-imagen-url"
              v-model="imagenUrl"
              type="url"
              maxlength="1000"
              placeholder="https://birriaelmuneco.com/media/..."
              class="min-h-10 w-full rounded-xl border bg-stone-950 px-3 text-xs text-stone-100"
              :class="imagenUrlValida ? 'border-stone-700' : 'border-red-500'"
            />
            <p v-if="!imagenUrlValida" class="text-[11px] text-red-400">
              Ingresa una dirección válida que comience con https://
            </p>
          </div>

          <!-- Programación opcional -->
          <div class="rounded-xl border border-stone-800 bg-stone-950/70 p-3 space-y-2.5">
            <label class="flex items-center gap-2 text-xs font-semibold text-stone-200 cursor-pointer">
              <input
                id="fb-programar-toggle"
                v-model="programarActivo"
                type="checkbox"
                class="h-4 w-4 accent-sky-500"
              />
              <CalendarClock class="h-4 w-4 text-sky-400 shrink-0" />
              <span>Programar publicación (+10 min a +30 días)</span>
            </label>
            <div v-if="programarActivo" class="space-y-1">
              <label for="fb-programar-fecha" class="sr-only">Fecha y hora de publicación</label>
              <input
                id="fb-programar-fecha"
                v-model="programarFechaLocal"
                type="datetime-local"
                class="min-h-10 w-full rounded-xl border bg-stone-900 px-3 text-xs text-stone-100"
                :class="errorProgramacion ? 'border-red-500' : 'border-stone-700'"
              />
              <p v-if="errorProgramacion" class="text-[11px] text-red-400">
                {{ errorProgramacion }}
              </p>
              <p v-else class="text-[11px] text-stone-400">
                Meta publicará automáticamente este contenido en la fecha y hora local seleccionada.
              </p>
            </div>
          </div>

          <!-- Vista previa ligera -->
          <div
            v-if="mensaje.trim() || (imagenUrl.trim() && imagenUrlValida)"
            class="rounded-xl border border-stone-800 bg-stone-950/90 p-3.5 space-y-2.5"
          >
            <p class="text-[11px] font-bold uppercase tracking-wider text-stone-400">Vista previa</p>
            <p v-if="mensaje.trim()" class="whitespace-pre-line text-xs leading-relaxed text-stone-200">
              {{ mensaje.trim() }}
            </p>
            <img
              v-if="imagenUrl.trim() && imagenUrlValida"
              :src="imagenUrl.trim()"
              alt="Vista previa de publicación en Facebook"
              class="max-h-48 w-full rounded-lg object-cover border border-stone-800"
            />
          </div>

          <div class="flex items-center justify-end gap-2 pt-2 border-t border-stone-800">
            <button
              type="button"
              class="min-h-10 rounded-xl border border-stone-700 px-4 text-xs font-semibold text-stone-300 hover:bg-stone-800 cursor-pointer"
              @click="emit('cerrar')"
            >
              Cancelar
            </button>
            <button
              type="submit"
              :disabled="!puedeEnviar"
              class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-sky-500 px-4 text-xs font-extrabold text-stone-950 hover:bg-sky-400 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
            >
              <Send class="h-3.5 w-3.5" />
              <span>{{ etiquetaBotonEnviar }}</span>
            </button>
          </div>
        </form>

        <!-- Historial reciente colapsable -->
        <div class="rounded-xl border border-stone-800 bg-stone-950/60 overflow-hidden">
          <button
            type="button"
            data-testid="btn-toggle-historial-fb"
            class="flex w-full items-center justify-between px-3.5 py-2.5 text-xs font-semibold text-stone-200 hover:bg-stone-800/50 cursor-pointer"
            @click="toggleHistorial"
          >
            <span class="inline-flex items-center gap-1.5">
              <History class="h-4 w-4 text-stone-400 shrink-0" />
              <span>Historial reciente</span>
            </span>
            <ChevronUp v-if="historialAbierto" class="h-4 w-4 text-stone-400" />
            <ChevronDown v-else class="h-4 w-4 text-stone-400" />
          </button>

          <div v-if="historialAbierto" class="border-t border-stone-800 p-3 space-y-2">
            <p v-if="cargandoHistorial" class="text-xs text-stone-400">Cargando historial...</p>
            <p v-else-if="errorHistorial" class="text-xs text-red-400">{{ errorHistorial }}</p>
            <p v-else-if="historial.length === 0" class="text-xs text-stone-500">
              Aún no hay publicaciones o programaciones registradas.
            </p>
            <ul v-else class="space-y-2 max-h-56 overflow-y-auto">
              <li
                v-for="item in historial"
                :key="item.id"
                class="rounded-lg border border-stone-800 bg-stone-900/80 p-2.5 text-xs space-y-1"
              >
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <span
                    class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-bold uppercase"
                    :class="claseBadgeEstado(item.estado)"
                  >
                    {{ item.estado }}
                  </span>
                  <span class="text-[11px] text-stone-400 tabular-nums">
                    {{ formatearFecha(item.programado_para ?? item.publicado_en ?? item.created_at) }}
                  </span>
                </div>
                <p class="line-clamp-2 text-stone-200">{{ item.mensaje }}</p>
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-stone-400">
                  <span>{{ item.producto_nombre ?? item.usuario_nombre ?? 'General' }}</span>
                  <a
                    v-if="item.permalink_url"
                    :href="item.permalink_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 text-sky-400 hover:underline"
                  >
                    <span>Abrir</span>
                    <ExternalLink class="h-3 w-3" />
                  </a>
                </div>
                <p v-if="item.error_mensaje" class="text-[11px] text-red-300">
                  {{ item.error_mensaje }}
                </p>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </Teleport>
</template>
