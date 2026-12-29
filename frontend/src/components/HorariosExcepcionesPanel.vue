<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { AlertTriangle, Ban, CalendarDays, CheckCircle2, Clock, Pencil, Plus, RefreshCw, Trash2 } from '@lucide/vue'
import {
  type AdminHorario,
  type AdminHorarioExcepcion,
  useAdminStore,
} from '../stores/admin'
import { useCatalogoStore } from '../stores/catalogo'
import { fechaHoyMexicoCity } from '../utils/fechaMexicoCity'

const admin = useAdminStore()
const catalogo = useCatalogoStore()
const aviso = ref<string | null>(null)

// Control de Menú Vigente y Caché
const overrideModo = ref<'auto' | 'manual'>('auto')
const overrideMenuId = ref<number | null>(null)
const overrideExpiracionTipo = ref<'hoy' | 'indefinido' | 'fecha'>('hoy')
const overrideExpiracionFecha = ref('')

// Excepción form
const excId = ref<number | undefined>(undefined)
const excFecha = ref('')
const excTipo = ref<'cerrado' | 'horario_especial'>('cerrado')
const excHoraInicio = ref('10:00')
const excHoraFin = ref('15:00')
const excMotivoInterno = ref('')
const excMensajePublico = ref('')
const excActivo = ref(true)

// Horario base form
const horId = ref<number | undefined>(undefined)
const horNombre = ref('')
const horInicio = ref('08:00')
const horFin = ref('17:00')
const horActivo = ref(true)
const horDias = ref<number[]>([1, 2, 3, 4, 5, 6, 7])
const horMenuIds = ref<number[]>([])

const DIAS_SEMANA: Array<{ value: number; label: string }> = [
  { value: 1, label: 'Lun' },
  { value: 2, label: 'Mar' },
  { value: 3, label: 'Mié' },
  { value: 4, label: 'Jue' },
  { value: 5, label: 'Vie' },
  { value: 6, label: 'Sáb' },
  { value: 7, label: 'Dom' },
]

const menusDisponibles = computed(() => catalogo.snapshot?.menus ?? [])

const nombresMenusVigentes = computed(() => {
  const ids = admin.menuOverride?.menu_vigente_ids ?? []
  if (ids.length === 0) return 'Sin menú vigente en este horario'
  return ids
    .map((id) => menusDisponibles.value.find((m) => m.id === id)?.nombre ?? `Menú #${id}`)
    .join(', ')
})

function sincronizarFormOverride() {
  const estado = admin.menuOverride
  if (!estado) return
  overrideModo.value = estado.modo
  if (estado.override) {
    overrideMenuId.value = estado.override.menu_id
    if (estado.override.expira_en) {
      overrideExpiracionTipo.value = 'fecha'
      overrideExpiracionFecha.value = estado.override.expira_en.slice(0, 16)
    } else {
      overrideExpiracionTipo.value = 'indefinido'
      overrideExpiracionFecha.value = ''
    }
  } else if (overrideMenuId.value === null && menusDisponibles.value.length > 0) {
    overrideMenuId.value = menusDisponibles.value[0].id
  }
}

onMounted(async () => {
  if (!catalogo.snapshot) {
    await catalogo.sincronizarCatalogo()
  }
  await Promise.all([
    admin.cargarHorarioExcepciones(),
    admin.cargarHorariosAdmin(),
    admin.cargarMenuOverride(),
  ])
  sincronizarFormOverride()
})

async function submitOverride() {
  aviso.value = null
  let expiraEn: string | null = null
  if (overrideModo.value === 'manual') {
    if (overrideExpiracionTipo.value === 'hoy') {
      expiraEn = `${fechaHoyMexicoCity()}T23:59:59-06:00`
    } else if (overrideExpiracionTipo.value === 'fecha' && overrideExpiracionFecha.value) {
      expiraEn = `${overrideExpiracionFecha.value}:00-06:00`
    }
  }
  try {
    await admin.guardarMenuOverride({
      modo: overrideModo.value,
      menu_id: overrideModo.value === 'manual' ? overrideMenuId.value : null,
      expira_en: expiraEn,
    })
    sincronizarFormOverride()
    aviso.value =
      overrideModo.value === 'manual'
        ? 'Override manual de menú activado y propagado.'
        : 'Menú restaurado a modo automático por horario.'
  } catch {
    // Error manejado en admin.error
  }
}

async function handleInvalidarCache() {
  aviso.value = null
  try {
    const res = await admin.invalidarCacheCatalogo()
    if (res) {
      aviso.value = `Caché invalidada (versión v${res.catalogo_version}). Las sesiones abiertas se actualizarán en ≤ 8s.`
    }
  } catch {
    // Error manejado en admin.error
  }
}

function limpiarExcepcion() {
  excId.value = undefined
  excFecha.value = ''
  excTipo.value = 'cerrado'
  excHoraInicio.value = '10:00'
  excHoraFin.value = '15:00'
  excMotivoInterno.value = ''
  excMensajePublico.value = ''
  excActivo.value = true
}

function editarExcepcion(e: AdminHorarioExcepcion) {
  excId.value = e.id
  excFecha.value = e.fecha
  excTipo.value = e.tipo
  excHoraInicio.value = e.hora_inicio ?? '10:00'
  excHoraFin.value = e.hora_fin ?? '15:00'
  excMotivoInterno.value = e.motivo_interno ?? ''
  excMensajePublico.value = e.mensaje_publico ?? ''
  excActivo.value = e.activo
}

async function submitExcepcion() {
  aviso.value = null
  try {
    await admin.guardarHorarioExcepcion({
      id: excId.value,
      fecha: excFecha.value,
      tipo: excTipo.value,
      hora_inicio: excTipo.value === 'horario_especial' ? excHoraInicio.value : null,
      hora_fin: excTipo.value === 'horario_especial' ? excHoraFin.value : null,
      motivo_interno: excMotivoInterno.value.trim() || null,
      mensaje_publico: excMensajePublico.value.trim() || null,
      activo: excActivo.value,
    })
    aviso.value = excId.value ? 'Excepción actualizada.' : 'Excepción registrada.'
    limpiarExcepcion()
  } catch {
    // Error manejado en admin.error
  }
}

async function borrarExcepcion(id: number) {
  aviso.value = null
  try {
    await admin.eliminarHorarioExcepcion(id)
    aviso.value = 'Excepción eliminada.'
  } catch {
    // Error manejado en admin.error
  }
}

function limpiarHorario() {
  horId.value = undefined
  horNombre.value = ''
  horInicio.value = '08:00'
  horFin.value = '17:00'
  horActivo.value = true
  horDias.value = [1, 2, 3, 4, 5, 6, 7]
  horMenuIds.value = []
}

function editarHorario(h: AdminHorario) {
  horId.value = h.id
  horNombre.value = h.nombre
  horInicio.value = h.hora_inicio.slice(0, 5)
  horFin.value = h.hora_fin.slice(0, 5)
  horActivo.value = h.activo
  horDias.value = h.dias.length > 0 ? [...h.dias] : [1, 2, 3, 4, 5, 6, 7]
  horMenuIds.value = h.menu_ids ? [...h.menu_ids] : []
}

async function submitHorario() {
  aviso.value = null
  if (horDias.value.length === 0) return
  try {
    await admin.guardarHorario({
      id: horId.value,
      nombre: horNombre.value.trim(),
      hora_inicio: horInicio.value,
      hora_fin: horFin.value,
      activo: horActivo.value,
      dias: horDias.value,
      menu_ids: horMenuIds.value,
    })
    aviso.value = horId.value ? 'Horario actualizado.' : 'Horario creado.'
    limpiarHorario()
  } catch {
    // Error manejado en admin.error (incluyendo HORARIO_OVERLAP)
  }
}

function formatDias(dias: number[]): string {
  if (!dias.length) return 'Todos los días'
  return dias
    .slice()
    .sort((a, b) => a - b)
    .map((d) => DIAS_SEMANA.find((item) => item.value === d)?.label ?? String(d))
    .join(', ')
}

function formatMenus(menuIds?: number[]): string {
  if (!menuIds || menuIds.length === 0) return '—'
  return menuIds
    .map((id) => menusDisponibles.value.find((m) => m.id === id)?.nombre ?? `#${id}`)
    .join(', ')
}
</script>

<template>
  <div class="space-y-6">
    <p v-if="aviso" class="rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">
      {{ aviso }}
    </p>
    <p
      v-if="admin.error"
      role="alert"
      class="flex items-center gap-2 rounded-xl border border-red-700/60 bg-red-950/60 px-4 py-2.5 text-xs text-red-200"
    >
      <AlertTriangle class="h-4 w-4 shrink-0 text-red-300" />
      <span>{{ admin.error }}</span>
    </p>

    <!-- Control de Menú Vigente y Caché -->
    <div class="rounded-2xl border border-birria-ambar/35 bg-stone-900/95 p-4 space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 class="text-sm font-bold text-birria-dorado">Control de Menú Vigente y Caché</h3>
          <p class="mt-0.5 text-xs text-stone-300">
            Estado actual:
            <span
              class="ml-1 inline-flex rounded-full px-2 py-0.5 text-[11px] font-bold"
              :class="admin.menuOverride?.modo === 'manual' ? 'bg-amber-950/80 text-amber-200' : 'bg-emerald-950/80 text-emerald-200'"
            >
              {{ admin.menuOverride?.modo === 'manual' ? 'Override manual' : 'Automático' }}
            </span>
            <span class="ml-2 font-semibold text-stone-100">{{ nombresMenusVigentes }}</span>
            <span v-if="admin.menuOverride" class="ml-2 text-[11px] text-stone-400">
              (v{{ admin.menuOverride.catalogo_version }})
            </span>
          </p>
        </div>

        <button
          type="button"
          :disabled="admin.loading"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-amber-500/50 bg-amber-950/60 px-3.5 text-xs font-bold text-amber-200 hover:bg-amber-900/60 disabled:opacity-50 cursor-pointer"
          @click="handleInvalidarCache"
        >
          <RefreshCw class="h-3.5 w-3.5 shrink-0" />
          <span>Invalidar caché en sesiones abiertas</span>
        </button>
      </div>

      <form class="grid gap-3 sm:grid-cols-4 items-end" @submit.prevent="submitOverride">
        <div>
          <label class="mb-1 block text-[11px] font-semibold text-stone-400">Modo de menú</label>
          <select
            v-model="overrideModo"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          >
            <option value="auto">Automático (según horario)</option>
            <option value="manual">Manual (override)</option>
          </select>
        </div>

        <div v-if="overrideModo === 'manual'">
          <label class="mb-1 block text-[11px] font-semibold text-stone-400">Menú activo</label>
          <select
            v-model.number="overrideMenuId"
            required
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          >
            <option v-for="m in menusDisponibles" :key="m.id" :value="m.id">
              {{ m.nombre }}
            </option>
          </select>
        </div>

        <div v-if="overrideModo === 'manual'">
          <label class="mb-1 block text-[11px] font-semibold text-stone-400">Vigencia del override</label>
          <select
            v-model="overrideExpiracionTipo"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          >
            <option value="hoy">Solo hoy (hasta 23:59 CST)</option>
            <option value="indefinido">Hasta revertir manualmente</option>
            <option value="fecha">Fecha/hora específica</option>
          </select>
          <input
            v-if="overrideExpiracionTipo === 'fecha'"
            v-model="overrideExpiracionFecha"
            type="datetime-local"
            required
            class="mt-1.5 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
          />
        </div>

        <div>
          <button
            type="submit"
            :disabled="admin.loading || (overrideModo === 'manual' && !overrideMenuId)"
            class="min-h-10 w-full rounded-xl bg-birria-guinda px-4 text-xs font-bold text-amber-100 disabled:opacity-50 cursor-pointer"
          >
            Aplicar modo de menú
          </button>
        </div>
      </form>
    </div>

    <!-- Excepciones de Calendario -->
    <div class="grid gap-4 lg:grid-cols-3">
      <form class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3" @submit.prevent="submitExcepcion">
        <div class="flex items-center gap-2 text-sm font-bold text-birria-dorado">
          <CalendarDays class="h-4 w-4 shrink-0" />
          <h3>{{ excId ? 'Editar Excepción' : 'Nueva Excepción de Calendario' }}</h3>
        </div>

        <div>
          <label class="mb-1 block text-[11px] font-semibold text-stone-400">Fecha</label>
          <input
            v-model="excFecha"
            type="date"
            required
            class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
          />
        </div>

        <div>
          <label class="mb-1 block text-[11px] font-semibold text-stone-400">Tipo de excepción</label>
          <select
            v-model="excTipo"
            class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
          >
            <option value="cerrado">Día cerrado (sin servicio)</option>
            <option value="horario_especial">Horario especial</option>
          </select>
        </div>

        <div v-if="excTipo === 'horario_especial'" class="grid grid-cols-2 gap-2">
          <div>
            <label class="mb-1 block text-[11px] font-semibold text-stone-400">Hora inicio</label>
            <input
              v-model="excHoraInicio"
              type="time"
              required
              class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
            />
          </div>
          <div>
            <label class="mb-1 block text-[11px] font-semibold text-stone-400">Hora fin</label>
            <input
              v-model="excHoraFin"
              type="time"
              required
              class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
            />
          </div>
        </div>

        <input
          v-model="excMotivoInterno"
          type="text"
          maxlength="160"
          placeholder="Motivo interno (ej. Día festivo / Fumigación)"
          class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
        />

        <textarea
          v-model="excMensajePublico"
          rows="2"
          maxlength="1000"
          placeholder="Mensaje público para WhatsApp y Landing (opcional)"
          class="w-full rounded-xl border border-stone-700 bg-stone-950 p-3 text-xs text-stone-100"
        />

        <label class="flex items-center gap-2 text-xs text-stone-200 cursor-pointer">
          <input v-model="excActivo" type="checkbox" class="h-4 w-4 accent-birria-ambar" />
          <span>Excepción activa</span>
        </label>

        <div class="flex gap-2">
          <button
            type="submit"
            :disabled="admin.loading"
            class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-birria-guinda px-4 text-xs font-bold text-amber-100 cursor-pointer"
          >
            <Plus v-if="!excId" class="h-4 w-4 shrink-0" />
            <span>{{ excId ? 'Actualizar Excepción' : 'Guardar Excepción' }}</span>
          </button>
          <button
            v-if="excId"
            type="button"
            class="min-h-11 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer"
            @click="limpiarExcepcion"
          >
            Cancelar
          </button>
        </div>
      </form>

      <div class="lg:col-span-2 rounded-2xl border border-stone-800 bg-stone-900/95 p-4 overflow-x-auto">
        <h3 class="mb-3 text-sm font-bold text-stone-200">Calendario de Excepciones</h3>
        <p v-if="admin.horarioExcepciones.length === 0" class="py-6 text-center text-xs text-stone-400">
          No hay días cerrados ni horarios especiales programados.
        </p>
        <table v-else class="w-full text-left text-xs">
          <thead>
            <tr class="border-b border-stone-800 text-stone-400">
              <th class="pb-2">Fecha</th>
              <th class="pb-2">Tipo / Horario</th>
              <th class="pb-2">Motivo / Mensaje</th>
              <th class="pb-2 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="e in admin.horarioExcepciones" :key="e.id" class="border-b border-stone-800/60">
              <td class="py-2.5 font-semibold tabular-nums text-stone-100">
                {{ e.fecha }}
                <span
                  v-if="!e.activo"
                  class="ml-1 rounded bg-stone-800 px-1.5 py-0.5 text-[10px] text-stone-400"
                >
                  Inactiva
                </span>
              </td>
              <td class="py-2.5">
                <span
                  v-if="e.tipo === 'cerrado'"
                  class="inline-flex items-center gap-1 rounded-full bg-red-950/70 px-2 py-0.5 text-[11px] font-semibold text-red-200"
                >
                  <Ban class="h-3 w-3 shrink-0" />
                  <span>Cerrado</span>
                </span>
                <span
                  v-else
                  class="inline-flex items-center gap-1 rounded-full bg-amber-950/70 px-2 py-0.5 text-[11px] font-semibold text-amber-200"
                >
                  <Clock class="h-3 w-3 shrink-0" />
                  <span>{{ e.hora_inicio }} – {{ e.hora_fin }}</span>
                </span>
              </td>
              <td class="py-2.5 text-stone-300">
                <p v-if="e.motivo_interno" class="font-semibold">{{ e.motivo_interno }}</p>
                <p v-if="e.mensaje_publico" class="text-[11px] text-stone-400">{{ e.mensaje_publico }}</p>
              </td>
              <td class="py-2.5 text-right space-x-2">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 rounded-lg border border-stone-700 px-2.5 py-1 text-[11px] text-stone-200 cursor-pointer"
                  @click="editarExcepcion(e)"
                >
                  <Pencil class="h-3 w-3 shrink-0" />
                  <span>Editar</span>
                </button>
                <button
                  type="button"
                  class="inline-flex items-center gap-1 rounded-lg border border-red-900/60 px-2.5 py-1 text-[11px] text-red-300 cursor-pointer"
                  @click="borrarExcepcion(e.id)"
                >
                  <Trash2 class="h-3 w-3 shrink-0" />
                  <span>Eliminar</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Horarios Base -->
    <div class="grid gap-4 lg:grid-cols-3">
      <form class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3" @submit.prevent="submitHorario">
        <div class="flex items-center gap-2 text-sm font-bold text-birria-dorado">
          <Clock class="h-4 w-4 shrink-0" />
          <h3>{{ horId ? 'Editar Horario Base' : 'Nuevo Horario Base' }}</h3>
        </div>

        <input
          v-model="horNombre"
          type="text"
          required
          maxlength="120"
          placeholder="Nombre (ej. Turno Matutino)"
          class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
        />

        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="mb-1 block text-[11px] font-semibold text-stone-400">Apertura</label>
            <input
              v-model="horInicio"
              type="time"
              required
              class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
            />
          </div>
          <div>
            <label class="mb-1 block text-[11px] font-semibold text-stone-400">Cierre</label>
            <input
              v-model="horFin"
              type="time"
              required
              class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
            />
          </div>
        </div>

        <div>
          <p class="mb-1 text-[11px] font-semibold text-stone-400">Días aplicables</p>
          <div class="flex flex-wrap gap-2">
            <label
              v-for="d in DIAS_SEMANA"
              :key="d.value"
              class="inline-flex items-center gap-1 rounded-lg border border-stone-700 bg-stone-950 px-2 py-1 text-[11px] text-stone-200 cursor-pointer"
            >
              <input v-model="horDias" type="checkbox" :value="d.value" class="accent-birria-ambar" />
              <span>{{ d.label }}</span>
            </label>
          </div>
        </div>

        <div v-if="menusDisponibles.length > 0">
          <p class="mb-1 text-[11px] font-semibold text-stone-400">Menús asignados</p>
          <div class="flex flex-wrap gap-2">
            <label
              v-for="m in menusDisponibles"
              :key="m.id"
              class="inline-flex items-center gap-1 rounded-lg border border-stone-700 bg-stone-950 px-2 py-1 text-[11px] text-stone-200 cursor-pointer"
            >
              <input v-model="horMenuIds" type="checkbox" :value="m.id" class="accent-birria-ambar" />
              <span>{{ m.nombre }}</span>
            </label>
          </div>
        </div>

        <label class="flex items-center gap-2 text-xs text-stone-200 cursor-pointer">
          <input v-model="horActivo" type="checkbox" class="h-4 w-4 accent-birria-ambar" />
          <span>Horario activo</span>
        </label>

        <div class="flex gap-2">
          <button
            type="submit"
            :disabled="admin.loading || horDias.length === 0"
            class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-birria-guinda px-4 text-xs font-bold text-amber-100 disabled:opacity-50 cursor-pointer"
          >
            <CheckCircle2 class="h-4 w-4 shrink-0" />
            <span>{{ horId ? 'Actualizar Horario' : 'Crear Horario' }}</span>
          </button>
          <button
            v-if="horId"
            type="button"
            class="min-h-11 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer"
            @click="limpiarHorario"
          >
            Cancelar
          </button>
        </div>
      </form>

      <div class="lg:col-span-2 rounded-2xl border border-stone-800 bg-stone-900/95 p-4 overflow-x-auto">
        <h3 class="mb-3 text-sm font-bold text-stone-200">Horarios Base</h3>
        <table class="w-full text-left text-xs">
          <thead>
            <tr class="border-b border-stone-800 text-stone-400">
              <th class="pb-2">Horario</th>
              <th class="pb-2">Ventana</th>
              <th class="pb-2">Días</th>
              <th class="pb-2">Menús</th>
              <th class="pb-2 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="h in admin.horarios" :key="h.id" class="border-b border-stone-800/60">
              <td class="py-2.5 font-semibold text-stone-100">
                {{ h.nombre }}
                <span v-if="h.es_vigente_ahora" class="ml-1 rounded bg-emerald-950/80 px-1.5 py-0.5 text-[10px] text-emerald-300">
                  Vigente hoy
                </span>
                <span v-if="!h.activo" class="ml-1 rounded bg-stone-800 px-1.5 py-0.5 text-[10px] text-stone-400">
                  Inactivo
                </span>
              </td>
              <td class="py-2.5 tabular-nums text-birria-dorado">
                {{ h.hora_inicio.slice(0, 5) }} – {{ h.hora_fin.slice(0, 5) }}
              </td>
              <td class="py-2.5 text-stone-300">{{ formatDias(h.dias) }}</td>
              <td class="py-2.5 text-stone-300">{{ formatMenus(h.menu_ids) }}</td>
              <td class="py-2.5 text-right">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 rounded-lg border border-stone-700 px-2.5 py-1 text-[11px] text-stone-200 cursor-pointer"
                  @click="editarHorario(h)"
                >
                  <Pencil class="h-3 w-3 shrink-0" />
                  <span>Editar</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
