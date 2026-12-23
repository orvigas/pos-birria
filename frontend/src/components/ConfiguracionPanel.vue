<script setup lang="ts">
import { onMounted, ref } from 'vue'
import {
  CheckCircle2,
  FolderPlus,
  Plus,
  Save,
  Settings,
  SlidersHorizontal,
} from '@lucide/vue'
import { apiFetch, ApiError } from '../services/api'
import { probarModeloIa, type PruebaModeloIa } from '../services/botNlu'
import { useAuthStore } from '../stores/auth'

interface ConfigParametro {
  id: number
  seccion_id: number
  llave: string
  etiqueta: string
  descripcion: string | null
  tipo: 'string' | 'text' | 'integer' | 'decimal' | 'boolean' | 'email' | 'phone' | 'url' | 'json'
  valor: string | null
  valor_default: string | null
  es_publico: boolean
  requerido: boolean
  orden_display: number
  activo: boolean
}

interface ConfigBloque {
  id: number
  codigo: string
  nombre: string
  descripcion: string | null
  orden_display: number
  parametros: ConfigParametro[]
}

interface ConfigSeccionResumen {
  id: number
  codigo: string
  nombre: string
  descripcion: string | null
  orden_display: number
  activo: boolean
  parametros_count: number
}

const auth = useAuthStore()
const bloques = ref<ConfigBloque[]>([])
const secciones = ref<ConfigSeccionResumen[]>([])
const valoresEdit = ref<Record<string, string>>({})
const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const aviso = ref<string | null>(null)
const showEstructura = ref(false)

const prueba = ref<PruebaModeloIa | null>(null)
const probando = ref(false)

async function probarModelo(): Promise<void> {
  if (!auth.token || probando.value) return
  probando.value = true
  prueba.value = null
  error.value = null
  try {
    prueba.value = await probarModeloIa((valoresEdit.value['bot.nlu_ia_modelo'] ?? '').trim(), auth.token, auth.terminal?.id)
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'No se pudo probar el modelo.'
  } finally {
    probando.value = false
  }
}

// Nueva sección
const nuevaSecCodigo = ref('')
const nuevaSecNombre = ref('')
const nuevaSecDesc = ref('')

// Nuevo parámetro
const nuevoParamSeccionId = ref<number>(0)
const nuevoParamLlave = ref('')
const nuevoParamEtiqueta = ref('')
const nuevoParamTipo = ref<ConfigParametro['tipo']>('string')
const nuevoParamValor = ref('')
const nuevoParamPublico = ref(false)

async function cargar(): Promise<void> {
  if (!auth.token) return
  loading.value = true
  error.value = null
  try {
    const [resBloques, resSecciones] = await Promise.all([
      apiFetch<{ data: ConfigBloque[] }>('/configuracion/bloques', {
        token: auth.token,
        terminalId: auth.terminal?.id,
      }),
      apiFetch<{ data: ConfigSeccionResumen[] }>('/configuracion/secciones', {
        token: auth.token,
        terminalId: auth.terminal?.id,
      }),
    ])
    bloques.value = resBloques.data
    secciones.value = resSecciones.data
    if (resSecciones.data.length > 0 && nuevoParamSeccionId.value === 0) {
      nuevoParamSeccionId.value = resSecciones.data[0].id
    }
    const map: Record<string, string> = {}
    for (const b of resBloques.data) {
      for (const p of b.parametros) {
        map[p.llave] = p.valor ?? p.valor_default ?? ''
      }
    }
    valoresEdit.value = map
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Error cargando configuración.'
  } finally {
    loading.value = false
  }
}

function isBoolTrue(llave: string): boolean {
  const val = (valoresEdit.value[llave] ?? '').toLowerCase()
  return val === 'true' || val === '1'
}

function toggleBool(llave: string): void {
  valoresEdit.value[llave] = isBoolTrue(llave) ? 'false' : 'true'
}

async function guardarLote(): Promise<void> {
  if (!auth.token || saving.value) return
  saving.value = true
  error.value = null
  aviso.value = null
  try {
    const parametros = Object.entries(valoresEdit.value).map(([llave, valor]) => ({
      llave,
      valor,
    }))
    const res = await apiFetch<{ data: { actualizados: number } }>('/configuracion/parametros/lote', {
      method: 'PUT',
      token: auth.token,
      terminalId: auth.terminal?.id,
      body: { parametros },
    })
    aviso.value = `Configuración guardada (${res.data.actualizados} cambio(s) aplicado(s)).`
    await cargar()
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'No se pudo guardar la configuración.'
  } finally {
    saving.value = false
  }
}

async function crearSeccion(): Promise<void> {
  if (!auth.token || !nuevaSecCodigo.value.trim() || !nuevaSecNombre.value.trim()) return
  error.value = null
  aviso.value = null
  try {
    await apiFetch('/configuracion/secciones', {
      method: 'POST',
      token: auth.token,
      terminalId: auth.terminal?.id,
      body: {
        codigo: nuevaSecCodigo.value.trim().toLowerCase(),
        nombre: nuevaSecNombre.value.trim(),
        descripcion: nuevaSecDesc.value.trim() || null,
        orden_display: secciones.value.length + 1,
      },
    })
    nuevaSecCodigo.value = ''
    nuevaSecNombre.value = ''
    nuevaSecDesc.value = ''
    aviso.value = 'Sección creada (aparecerá como bloque en cuanto agregues al menos 1 parámetro).'
    await cargar()
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Error creando sección.'
  }
}

async function crearParametro(): Promise<void> {
  if (!auth.token || !nuevoParamSeccionId.value || !nuevoParamLlave.value.trim() || !nuevoParamEtiqueta.value.trim()) return
  error.value = null
  aviso.value = null
  try {
    await apiFetch('/configuracion/parametros', {
      method: 'POST',
      token: auth.token,
      terminalId: auth.terminal?.id,
      body: {
        seccion_id: nuevoParamSeccionId.value,
        llave: nuevoParamLlave.value.trim().toLowerCase(),
        etiqueta: nuevoParamEtiqueta.value.trim(),
        tipo: nuevoParamTipo.value,
        valor: nuevoParamValor.value.trim() || null,
        valor_default: nuevoParamValor.value.trim() || null,
        es_publico: nuevoParamPublico.value,
      },
    })
    nuevoParamLlave.value = ''
    nuevoParamEtiqueta.value = ''
    nuevoParamValor.value = ''
    nuevoParamPublico.value = false
    aviso.value = 'Parámetro creado y bloque actualizado.'
    await cargar()
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Error creando parámetro.'
  }
}

onMounted(() => {
  void cargar()
})
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <div>
        <h3 class="inline-flex items-center gap-1.5 text-sm font-bold text-stone-100">
          <Settings class="h-4 w-4 shrink-0 text-birria-dorado" />
          <span>Configuración Dinámica del Sistema</span>
        </h3>
        <p class="text-xs text-stone-400">
          Parámetros globales del negocio, bot de WhatsApp, envíos, cuenta bancaria y tiempos de preparación.
        </p>
      </div>
      <div class="flex items-center gap-2">
        <button
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-stone-200 cursor-pointer"
          @click="showEstructura = !showEstructura"
        >
          <Plus v-if="!showEstructura" class="h-3.5 w-3.5 shrink-0" />
          <span>{{ showEstructura ? 'Ocultar secciones/alta' : 'Secciones / Parámetros' }}</span>
        </button>
        <button
          type="button"
          :disabled="saving || loading"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-emerald-700 px-4 text-xs font-bold text-white hover:bg-emerald-600 cursor-pointer disabled:opacity-50"
          @click="guardarLote"
        >
          <Save class="h-4 w-4 shrink-0" />
          <span>{{ saving ? 'Guardando...' : 'Guardar cambios' }}</span>
        </button>
      </div>
    </div>

    <p v-if="aviso" class="rounded-xl border border-emerald-700/60 bg-emerald-950/60 px-4 py-2.5 text-xs text-emerald-200">
      {{ aviso }}
    </p>
    <p v-if="error" class="rounded-xl border border-red-700/60 bg-red-950/60 px-4 py-2.5 text-xs text-red-200">
      {{ error }}
    </p>

    <!-- Alta dinámica de secciones y parámetros -->
    <div v-if="showEstructura" class="grid gap-4 rounded-2xl border border-birria-ambar/40 bg-stone-900/95 p-4 md:grid-cols-2">
      <form class="space-y-2.5" @submit.prevent="crearSeccion">
        <h4 class="text-xs font-bold uppercase tracking-wider text-birria-dorado">Nueva Sección</h4>
        <input
          v-model="nuevaSecCodigo"
          type="text"
          placeholder="Código (ej: promociones_bot)"
          required
          class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
        />
        <input
          v-model="nuevaSecNombre"
          type="text"
          placeholder="Nombre visible"
          required
          class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
        />
        <input
          v-model="nuevaSecDesc"
          type="text"
          placeholder="Descripción (opcional)"
          class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
        />
        <button type="submit" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-birria-guinda px-3.5 text-xs font-bold text-amber-100 cursor-pointer">
          <FolderPlus class="h-4 w-4 shrink-0" />
          <span>Crear sección</span>
        </button>
      </form>

      <form class="space-y-2.5" @submit.prevent="crearParametro">
        <h4 class="text-xs font-bold uppercase tracking-wider text-birria-dorado">Nuevo Parámetro</h4>
        <select
          v-model.number="nuevoParamSeccionId"
          class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
        >
          <option v-for="sec in secciones" :key="sec.id" :value="sec.id">
            {{ sec.nombre }} ({{ sec.parametros_count }} params)
          </option>
        </select>
        <div class="grid grid-cols-2 gap-2">
          <input
            v-model="nuevoParamLlave"
            type="text"
            placeholder="Llave (ej: bot.saludo)"
            required
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          />
          <select
            v-model="nuevoParamTipo"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          >
            <option value="string">Texto corto</option>
            <option value="text">Texto largo</option>
            <option value="boolean">Switch (Sí/No)</option>
            <option value="integer">Entero</option>
            <option value="decimal">Decimal</option>
            <option value="phone">Teléfono</option>
            <option value="email">Correo</option>
            <option value="url">URL</option>
          </select>
        </div>
        <input
          v-model="nuevoParamEtiqueta"
          type="text"
          placeholder="Etiqueta visible"
          required
          class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
        />
        <div class="flex items-center gap-3">
          <input
            v-model="nuevoParamValor"
            type="text"
            placeholder="Valor inicial"
            class="min-h-10 flex-1 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          />
          <label class="inline-flex items-center gap-1.5 text-xs text-stone-300 cursor-pointer">
            <input v-model="nuevoParamPublico" type="checkbox" />
            Público
          </label>
        </div>
        <button type="submit" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-birria-guinda px-3.5 text-xs font-bold text-amber-100 cursor-pointer">
          <Plus class="h-4 w-4 shrink-0" />
          <span>Agregar parámetro</span>
        </button>
      </form>
    </div>

    <!-- Bloques dinámicos (solo secciones con al menos 1 parámetro activo) -->
    <div v-if="loading" class="rounded-2xl border border-stone-800 bg-stone-900/60 p-6 text-center text-xs text-stone-400">
      Cargando bloques de configuración...
    </div>

    <div v-else class="grid gap-4 md:grid-cols-2">
      <section
        v-for="bloque in bloques"
        :key="bloque.id"
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3"
      >
        <div class="border-b border-stone-800 pb-2">
          <h4 class="inline-flex items-center gap-1.5 text-sm font-bold text-birria-dorado">
            <SlidersHorizontal class="h-4 w-4 shrink-0" />
            <span>{{ bloque.nombre }}</span>
          </h4>
          <p v-if="bloque.descripcion" class="text-[11px] text-stone-400">{{ bloque.descripcion }}</p>
        </div>

        <div class="space-y-3">
          <div v-for="param in bloque.parametros" :key="param.id" class="space-y-1">
            <div v-if="param.tipo === 'boolean'" class="flex items-center justify-between gap-3 rounded-xl border border-stone-800 bg-stone-950/70 px-3 py-2.5">
              <div>
                <p class="text-xs font-semibold text-stone-100">{{ param.etiqueta }}</p>
                <p v-if="param.descripcion" class="text-[11px] text-stone-400">{{ param.descripcion }}</p>
              </div>
              <button
                type="button"
                class="inline-flex min-h-9 min-w-16 items-center justify-center gap-1 rounded-full px-3 text-xs font-extrabold cursor-pointer transition"
                :class="isBoolTrue(param.llave) ? 'bg-emerald-600 text-white' : 'bg-stone-700 text-stone-300'"
                @click="toggleBool(param.llave)"
              >
                <CheckCircle2 v-if="isBoolTrue(param.llave)" class="h-3.5 w-3.5 shrink-0" />
                <span>{{ isBoolTrue(param.llave) ? 'ACTIVO' : 'APAGADO' }}</span>
              </button>
            </div>

            <label v-else class="block space-y-1">
              <span class="flex items-center justify-between text-xs font-medium text-stone-300">
                <span>{{ param.etiqueta }}</span>
                <span class="font-mono text-[10px] text-stone-500">{{ param.llave }}</span>
              </span>
              <textarea
                v-if="param.tipo === 'text'"
                v-model="valoresEdit[param.llave]"
                rows="2"
                class="w-full rounded-xl border border-stone-700 bg-stone-950 px-3 py-2 text-xs text-stone-100"
              />
              <input
                v-else
                v-model="valoresEdit[param.llave]"
                :type="param.tipo === 'integer' || param.tipo === 'decimal' ? 'number' : param.tipo === 'email' ? 'email' : 'text'"
                :step="param.tipo === 'decimal' ? 'any' : '1'"
                class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
              />
              <span v-if="param.descripcion" class="block text-[11px] text-stone-500">{{ param.descripcion }}</span>
            </label>

            <div v-if="param.llave === 'bot.nlu_ia_modelo'" class="space-y-1" data-tour="probar-modelo-ia">
              <button
                type="button"
                :disabled="probando"
                class="min-h-10 rounded-xl border border-stone-700 px-3 text-xs font-bold text-stone-200 cursor-pointer disabled:opacity-50"
                @click="probarModelo"
              >
                {{ probando ? 'Probando...' : 'Probar modelo' }}
              </button>
              <div v-if="prueba" class="rounded-xl border border-stone-800 bg-stone-950/70 px-3 py-2 text-[11px]" :class="prueba.ok ? 'text-emerald-200' : 'text-red-200'">
                <p>Frase de ejemplo: "{{ prueba.texto }}"</p>
                <p v-if="!prueba.ok">{{ prueba.error }}</p>
                <template v-else>
                  <p>Respondió en {{ (prueba.latency_ms / 1000).toFixed(1) }} s:</p>
                  <p v-for="(item, i) in prueba.items" :key="i">{{ item.cantidad }}x {{ item.nombre }}<span v-if="item.notas"> ({{ item.notas }})</span></p>
                  <p v-if="!prueba.items.length">No identificó productos.</p>
                </template>
              </div>
            </div>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>
