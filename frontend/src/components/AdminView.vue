<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  BarChart3,
  BookOpen,
  CalendarClock,
  Megaphone,
  Package,
  Settings,
  Share2,
  Star,
  Users,
  UtensilsCrossed,
  Wallet, Layers } from '@lucide/vue'
import { useAdminStore, type AdminProducto, type AdminUsuario } from '../stores/admin'
import { useAuthStore } from '../stores/auth'
import { useCatalogoStore } from '../stores/catalogo'
import ConfiguracionPanel from './ConfiguracionPanel.vue'
import { centavosAPesos, pesosACentavos } from '../stores/ordenes'
import CombosPanel from './CombosPanel.vue'
import CampanasAdminPanel from './CampanasAdminPanel.vue'
import FinanzasPanel from './FinanzasPanel.vue'
import HorariosExcepcionesPanel from './HorariosExcepcionesPanel.vue'
import InventarioPanel from './InventarioPanel.vue'
import PublicarFacebookModal from './PublicarFacebookModal.vue'
import RecetasPanel from './RecetasPanel.vue'
import ReportesPanel from './ReportesPanel.vue'
import ReglasUpsellPanel from './ReglasUpsellPanel.vue'

const auth = useAuthStore()
const admin = useAdminStore()
const catalogo = useCatalogoStore()

const subTab = ref<'productos' | 'horarios' | 'campanas' | 'combos' | 'inventario' | 'recetas' | 'finanzas' | 'reportes' | 'usuarios' | 'configuracion'>(
  auth.hasPermission('catalogo.gestionar')
    ? 'productos'
    : auth.hasPermission('inventario.ver')
      ? 'inventario'
      : auth.hasPermission('recetas.gestionar')
        ? 'recetas'
        : auth.hasPermission('finanzas.ver')
          ? 'finanzas'
          : auth.hasPermission('configuracion.gestionar')
            ? 'configuracion'
            : 'usuarios',
)
const aviso = ref<string | null>(null)

// Form Producto
const prodId = ref<number | undefined>(undefined)
const prodNombre = ref('')
const prodDescripcion = ref('')
const prodSku = ref('')
const prodPrecio = ref('')
const prodCatId = ref<number | null>(null)
const prodMenuIds = ref<number[]>([])
const mostrarEliminados = ref(false)
const productoGaleria = ref<AdminProducto | null>(null)
const facebookModalAbierto = ref(false)
const productoParaFacebook = ref<AdminProducto | null>(null)
const confirmacionEliminar = ref<{
  tipo: 'producto' | 'usuario'
  id: number
  nombre: string
} | null>(null)
const pinEliminar = ref('')
const errorEliminarPin = ref<string | null>(null)
const eliminando = ref(false)

function solicitarEliminarProducto(p: AdminProducto): void {
  pinEliminar.value = ''
  errorEliminarPin.value = null
  confirmacionEliminar.value = { tipo: 'producto', id: p.id, nombre: p.nombre }
}

function solicitarEliminarUsuario(u: AdminUsuario): void {
  pinEliminar.value = ''
  errorEliminarPin.value = null
  confirmacionEliminar.value = { tipo: 'usuario', id: u.id, nombre: u.nombre }
}

function cerrarModalEliminar(): void {
  if (eliminando.value) return
  confirmacionEliminar.value = null
  pinEliminar.value = ''
  errorEliminarPin.value = null
}

async function confirmarEliminacion(): Promise<void> {
  const objetivo = confirmacionEliminar.value
  if (!objetivo || eliminando.value) return
  const pin = pinEliminar.value.trim()
  if (pin.length < 4) {
    errorEliminarPin.value = 'Ingresa un PIN de supervisor válido (mínimo 4 dígitos).'
    return
  }

  eliminando.value = true
  errorEliminarPin.value = null
  try {
    if (objetivo.tipo === 'producto') {
      await admin.eliminarProducto(objetivo.id, pin)
      aviso.value = `Producto "${objetivo.nombre}" eliminado. Puedes restaurarlo en "Eliminados".`
    } else {
      await admin.eliminarUsuario(objetivo.id, pin)
      aviso.value = `Usuario "${objetivo.nombre}" eliminado.`
    }
    confirmacionEliminar.value = null
    pinEliminar.value = ''
  } catch (err) {
    errorEliminarPin.value = err instanceof Error ? err.message : 'PIN inválido o no se pudo eliminar.'
  } finally {
    eliminando.value = false
  }
}

async function onRestaurarProducto(p: AdminProducto): Promise<void> {
  try {
    await admin.restaurarProducto(p.id)
    aviso.value = `Producto "${p.nombre}" restaurado y catálogo sincronizado.`
  } catch {
    // Error en admin.error
  }
}

function abrirPublicarFacebook(p: AdminProducto | null = null): void {
  productoParaFacebook.value = p
  facebookModalAbierto.value = true
}

function onPublicadoFacebook(resultado?: { estado?: string }): void {
  aviso.value =
    resultado?.estado === 'programada'
      ? 'Publicación programada en la página de Facebook.'
      : 'Publicación enviada a la página de Facebook.'
}

const ROLES_DISPONIBLES: Array<{ value: string; label: string }> = [
  { value: 'cajero', label: 'Cajero' },
  { value: 'repartidor', label: 'Repartidor' },
  { value: 'gerente', label: 'Gerente' },
  { value: 'administrador', label: 'Administrador' },
]

// Form Usuario
const usrId = ref<number | undefined>(undefined)
const usrNombre = ref('')
const usrEmail = ref('')
const usrPassword = ref('')
const usrPin = ref('')
const usrRoles = ref<string[]>(['cajero'])

onMounted(async () => {
  await catalogo.hidratarDesdeDexie()
  if (auth.hasPermission('catalogo.gestionar')) {
    await Promise.all([admin.cargarProductos(), admin.cargarProductosEliminados(), admin.cargarCombos()])
  }
  if (auth.hasPermission('seguridad.usuarios.gestionar')) {
    await admin.cargarUsuarios()
  }
})

const prodTipo = ref<AdminProducto['tipo']>('simple')
const prodComboGrupoIds = ref<number[]>([])

/** Grupos donde el producto puede ser opción, con el extra que resultará con el precio capturado. */
const opcionesCombo = computed(() =>
  admin.combos.flatMap((combo) =>
    combo.grupos.map((grupo) => {
      let extra = 'extra manual ($0 si es nuevo)'
      if (grupo.precio_incluido_mxn !== null) {
        const diferencia = pesosACentavos(String(prodPrecio.value || '0')) - pesosACentavos(grupo.precio_incluido_mxn)
        extra = diferencia > 0 ? `+$${centavosAPesos(diferencia)}` : 'sin extra'
      }
      return { id: grupo.id, etiqueta: `${combo.nombre} · ${grupo.nombre}`, extra }
    }),
  ),
)

function editarProducto(p: AdminProducto): void {
  prodTipo.value = p.tipo
  prodComboGrupoIds.value = [...(p.combo_grupo_ids ?? [])]
  prodId.value = p.id
  prodNombre.value = p.nombre
  prodDescripcion.value = p.descripcion ?? ''
  prodSku.value = p.sku ?? ''
  prodPrecio.value = p.precio_base_mxn
  prodCatId.value = p.categorias[0]?.id ?? null
  prodMenuIds.value = [...(p.menu_ids ?? [])]
}

function limpiarProducto(): void {
  prodTipo.value = 'simple'
  prodComboGrupoIds.value = []
  prodId.value = undefined
  prodNombre.value = ''
  prodDescripcion.value = ''
  prodSku.value = ''
  prodPrecio.value = ''
  prodCatId.value = null
  prodMenuIds.value = []
}

async function submitProducto(abrirFacebookDespues = false): Promise<void> {
  if (!prodNombre.value.trim() || !prodPrecio.value) return
  try {
    const eraEdicion = prodId.value !== undefined
    const guardado = await admin.guardarProducto({
      id: prodId.value,
      sku: prodSku.value.trim() || null,
      nombre: prodNombre.value.trim(),
      descripcion: prodDescripcion.value.trim() || null,
      precio_base_mxn: prodPrecio.value,
      ...(prodCatId.value ? { categoria_ids: [prodCatId.value] } : {}),
      ...(prodMenuIds.value.length > 0 ? { menu_ids: prodMenuIds.value } : {}),
      // Solo se envía si las casillas se cargaron: así nunca se borra por accidente
      ...(prodTipo.value === 'simple' && admin.combos.length > 0 ? { combo_grupo_ids: prodComboGrupoIds.value } : {}),
    })
    aviso.value = eraEdicion ? 'Producto actualizado y caché sincronizada.' : 'Producto creado y caché sincronizada.'
    limpiarProducto()
    if (abrirFacebookDespues && guardado) {
      abrirPublicarFacebook(guardado)
    }
  } catch {
    // Error en admin.error
  }
}

function abrirGaleria(p: AdminProducto): void {
  productoGaleria.value = p
}

async function onSubirArchivo(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file || !productoGaleria.value) return
  try {
    await admin.subirImagenProducto(productoGaleria.value.id, file)
    productoGaleria.value = admin.productos.find((x) => x.id === productoGaleria.value?.id) ?? null
    aviso.value = 'Imagen subida a la galería.'
  } finally {
    input.value = ''
  }
}

async function onMarcarPrincipal(imagenId: number): Promise<void> {
  if (!productoGaleria.value) return
  await admin.marcarImagenPrincipal(productoGaleria.value.id, imagenId)
  productoGaleria.value = admin.productos.find((x) => x.id === productoGaleria.value?.id) ?? null
}

async function onEliminarImagen(imagenId: number): Promise<void> {
  if (!productoGaleria.value) return
  await admin.eliminarImagenProducto(productoGaleria.value.id, imagenId)
  productoGaleria.value = admin.productos.find((x) => x.id === productoGaleria.value?.id) ?? null
}

function editarUsuario(u: AdminUsuario): void {
  usrId.value = u.id
  usrNombre.value = u.nombre
  usrEmail.value = u.email
  usrPassword.value = ''
  usrPin.value = ''
  usrRoles.value = u.roles.length > 0 ? [...u.roles] : ['cajero']
}

function limpiarUsuario(): void {
  usrId.value = undefined
  usrNombre.value = ''
  usrEmail.value = ''
  usrPassword.value = ''
  usrPin.value = ''
  usrRoles.value = ['cajero']
}

function toggleUsrRol(rol: string): void {
  if (usrRoles.value.includes(rol)) {
    if (usrRoles.value.length > 1) {
      usrRoles.value = usrRoles.value.filter((r) => r !== rol)
    }
    return
  }
  usrRoles.value = [...usrRoles.value, rol]
}

async function submitUsuario(): Promise<void> {
  if (!usrNombre.value.trim() || !usrEmail.value.trim() || usrRoles.value.length === 0) return
  try {
    await admin.guardarUsuario({
      id: usrId.value,
      nombre: usrNombre.value.trim(),
      email: usrEmail.value.trim(),
      ...(usrPassword.value ? { password: usrPassword.value } : {}),
      ...(usrPin.value ? { pin: usrPin.value } : {}),
      roles: usrRoles.value,
    })
    aviso.value = usrId.value ? 'Usuario actualizado.' : 'Usuario creado.'
    limpiarUsuario()
  } catch {
    // Error en admin.error
  }
}
</script>

<template>
  <section class="w-full max-w-5xl space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <div>
        <h2 class="text-base font-bold text-stone-100">Administración POS</h2>
        <p class="text-xs text-stone-400">Gestión de catálogo con invalidación automática de caché y control de usuarios/PIN.</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button
          v-if="auth.hasPermission('catalogo.gestionar')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'productos' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'productos'"
        >
          <UtensilsCrossed class="h-4 w-4 shrink-0" />
          <span>Productos y Precios</span>
        </button>
        <button
          v-if="auth.hasPermission('catalogo.gestionar')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'horarios' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'horarios'"
        >
          <CalendarClock class="h-4 w-4 shrink-0" />
          <span>Horarios y Excepciones</span>
        </button>
        <button
          v-if="auth.hasPermission('catalogo.gestionar')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'campanas' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'campanas'"
        >
          <Megaphone class="h-4 w-4 shrink-0" />
          <span>Campañas</span>
        </button>
        <button
          v-if="auth.hasPermission('catalogo.gestionar')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'combos' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'combos'"
        >
          <Layers class="h-4 w-4 shrink-0" />
          <span>Combos</span>
        </button>
        <button
          v-if="auth.hasPermission('inventario.ver')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'inventario' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'inventario'"
        >
          <Package class="h-4 w-4 shrink-0" />
          <span>Inventario</span>
        </button>
        <button
          v-if="auth.hasPermission('recetas.gestionar')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'recetas' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'recetas'"
        >
          <BookOpen class="h-4 w-4 shrink-0" />
          <span>Recetas</span>
        </button>
        <button
          v-if="auth.hasPermission('finanzas.ver')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'finanzas' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'finanzas'"
        >
          <Wallet class="h-4 w-4 shrink-0" />
          <span>Finanzas</span>
        </button>
        <button
          v-if="auth.hasPermission('finanzas.ver')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'reportes' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'reportes'"
        >
          <BarChart3 class="h-4 w-4 shrink-0" />
          <span>Reportes</span>
        </button>
        <button
          v-if="auth.hasPermission('seguridad.usuarios.gestionar')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'usuarios' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'usuarios'"
        >
          <Users class="h-4 w-4 shrink-0" />
          <span>Usuarios y PIN</span>
        </button>
        <button
          v-if="auth.hasPermission('configuracion.gestionar')"
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'configuracion' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'configuracion'"
        >
          <Settings class="h-4 w-4 shrink-0" />
          <span>Configuración</span>
        </button>
      </div>
    </div>

    <p v-if="aviso" class="rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">{{ aviso }}</p>
    <p v-if="admin.error" class="rounded-xl border border-red-700/60 bg-red-950/50 px-4 py-2.5 text-xs text-red-200">{{ admin.error }}</p>

    <InventarioPanel v-if="subTab === 'inventario' && auth.hasPermission('inventario.ver')" />
    <RecetasPanel v-if="subTab === 'recetas' && auth.hasPermission('recetas.gestionar')" />
    <FinanzasPanel v-if="subTab === 'finanzas' && auth.hasPermission('finanzas.ver')" />
    <ReportesPanel v-if="subTab === 'reportes' && auth.hasPermission('finanzas.ver')" />
    <ConfiguracionPanel v-if="subTab === 'configuracion' && auth.hasPermission('configuracion.gestionar')" />
    <HorariosExcepcionesPanel v-if="subTab === 'horarios' && auth.hasPermission('catalogo.gestionar')" />
    <CombosPanel v-if="subTab === 'combos' && auth.hasPermission('catalogo.gestionar')" />
    <CampanasAdminPanel v-if="subTab === 'campanas' && auth.hasPermission('catalogo.gestionar')" />

    <!-- Sub-vista Productos -->
    <div v-if="subTab === 'productos'" class="grid gap-4 lg:grid-cols-3">
      <form class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3" @submit.prevent="submitProducto(false)">
        <h3 class="text-sm font-bold text-birria-dorado">{{ prodId ? 'Editar Producto' : 'Nuevo Producto' }}</h3>
        <input v-model="prodNombre" name="prod_nombre" required placeholder="Nombre del producto" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <textarea v-model="prodDescripcion" name="prod_descripcion" rows="2" placeholder="Descripción para menú público (opcional)" class="w-full rounded-xl border border-stone-700 bg-stone-950 p-3 text-sm text-stone-100" />
        <input v-model="prodSku" name="prod_sku" placeholder="SKU opcional" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <input v-model="prodPrecio" name="prod_precio" required type="number" step="0.01" placeholder="Precio MXN" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <select v-model="prodCatId" name="prod_categoria" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100">
          <option :value="null">Categoría...</option>
          <option v-for="c in catalogo.categorias" :key="c.id" :value="c.id">{{ c.nombre }}</option>
        </select>
        <div v-if="catalogo.snapshot?.menus.length" class="space-y-1">
          <p class="text-[11px] font-semibold text-stone-400">Menús donde aparece</p>
          <label v-for="m in catalogo.snapshot.menus" :key="m.id" class="flex items-center gap-2 text-xs text-stone-200">
            <input v-model="prodMenuIds" type="checkbox" :value="m.id" />
            {{ m.nombre }}
          </label>
        </div>
        <fieldset v-if="prodTipo === 'simple' && opcionesCombo.length > 0" data-testid="opciones-combo" class="space-y-1">
          <legend class="text-[11px] font-semibold text-stone-400">Opción en combos</legend>
          <label v-for="o in opcionesCombo" :key="o.id" class="flex min-h-9 items-center gap-2 text-xs text-stone-200">
            <input v-model="prodComboGrupoIds" type="checkbox" :value="o.id" />
            <span class="flex-1">
              {{ o.etiqueta }}
              <span class="block font-semibold text-birria-dorado">{{ o.extra }}</span>
            </span>
          </label>
        </fieldset>
        <div class="flex flex-col gap-2">
          <div class="flex gap-2">
            <button type="submit" :disabled="admin.loading" class="min-h-11 flex-1 rounded-xl bg-birria-guinda text-xs font-bold text-amber-100 cursor-pointer">
              {{ prodId ? 'Actualizar' : 'Crear Producto' }}
            </button>
            <button v-if="prodId" type="button" class="min-h-11 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer" @click="limpiarProducto">
              Cancelar
            </button>
          </div>
          <button
            v-if="auth.hasPermission('catalogo.gestionar')"
            type="button"
            :disabled="admin.loading || !prodNombre.trim() || !prodPrecio"
            data-testid="btn-guardar-y-publicar-facebook"
            class="inline-flex min-h-10 w-full items-center justify-center gap-1.5 rounded-xl border border-sky-500/50 bg-sky-950/60 px-3 text-xs font-bold text-sky-200 hover:bg-sky-900/70 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
            @click="submitProducto(true)"
          >
            <Share2 class="h-3.5 w-3.5 shrink-0" />
            <span>Guardar y Publicar en Facebook</span>
          </button>
        </div>
      </form>

      <div class="lg:col-span-2 rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3 overflow-x-auto">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-2">
            <h3 class="text-sm font-bold text-stone-100">{{ mostrarEliminados ? 'Productos Eliminados' : 'Catálogo Activo' }}</h3>
            <div class="inline-flex rounded-xl border border-stone-800 bg-stone-950 p-0.5 text-xs">
              <button
                type="button"
                class="min-h-8 rounded-lg px-2.5 font-semibold cursor-pointer"
                :class="!mostrarEliminados ? 'bg-stone-800 text-amber-200' : 'text-stone-400 hover:text-stone-200'"
                @click="mostrarEliminados = false"
              >
                Activos ({{ admin.productos.length }})
              </button>
              <button
                type="button"
                class="min-h-8 rounded-lg px-2.5 font-semibold cursor-pointer"
                :class="mostrarEliminados ? 'bg-stone-800 text-amber-200' : 'text-stone-400 hover:text-stone-200'"
                @click="mostrarEliminados = true"
              >
                Eliminados ({{ admin.productosEliminados.length }})
              </button>
            </div>
          </div>
          <button
            v-if="auth.hasPermission('catalogo.gestionar') && !mostrarEliminados"
            type="button"
            class="inline-flex min-h-9 items-center gap-1.5 rounded-xl border border-sky-500/50 bg-sky-950/60 px-3 text-xs font-bold text-sky-200 hover:bg-sky-900/70 cursor-pointer"
            @click="abrirPublicarFacebook(null)"
          >
            <Share2 class="h-3.5 w-3.5 shrink-0" />
            <span>Publicar en Facebook</span>
          </button>
        </div>
        <table v-if="!mostrarEliminados" class="w-full text-left text-xs">
          <thead class="border-b border-stone-800 text-stone-400">
            <tr>
              <th class="py-2">Producto</th>
              <th class="py-2">Tipo</th>
              <th class="py-2 text-right">Precio</th>
              <th class="py-2 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-800/70">
            <tr v-for="p in admin.productos" :key="p.id">
              <td class="py-2.5 pr-2 font-semibold text-stone-100">{{ p.nombre }}</td>
              <td class="py-2.5 pr-2 uppercase text-stone-400">{{ p.tipo }}</td>
              <td class="py-2.5 pr-2 text-right font-bold tabular-nums text-birria-dorado">${{ p.precio_base_mxn }}</td>
              <td class="py-2.5">
                <div class="flex flex-wrap justify-end gap-2">
                  <button
                    type="button"
                    class="min-h-9 rounded-lg border border-sky-500/40 bg-sky-950/40 px-2.5 py-1.5 text-xs font-semibold text-sky-300 hover:bg-sky-900/50 cursor-pointer"
                    @click="abrirPublicarFacebook(p)"
                  >
                    Facebook
                  </button>
                  <button
                    type="button"
                    class="min-h-9 rounded-lg border border-sky-400/40 bg-stone-950 px-2.5 py-1.5 text-xs font-semibold text-sky-200 hover:bg-stone-800 cursor-pointer"
                    @click="abrirGaleria(p)"
                  >
                    Fotos ({{ p.imagenes?.length ?? 0 }})
                  </button>
                  <button
                    type="button"
                    class="min-h-9 rounded-lg border border-amber-500/40 bg-amber-950/30 px-2.5 py-1.5 text-xs font-semibold text-amber-300 hover:bg-amber-900/40 cursor-pointer"
                    @click="editarProducto(p)"
                  >
                    Editar
                  </button>
                  <button
                    v-if="p.sku !== 'SYS-CUSTOM'"
                    type="button"
                    class="min-h-9 rounded-lg border border-red-500/40 bg-red-950/30 px-2.5 py-1.5 text-xs font-semibold text-red-300 hover:bg-red-900/40 cursor-pointer"
                    @click="solicitarEliminarProducto(p)"
                  >
                    Eliminar
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-else class="space-y-2">
          <p v-if="admin.productosEliminados.length === 0" class="py-6 text-center text-xs text-stone-500">
            No hay productos eliminados.
          </p>
          <table v-else class="w-full text-left text-xs">
            <thead class="border-b border-stone-800 text-stone-400">
              <tr>
                <th class="py-2">Producto</th>
                <th class="py-2 text-right">Precio</th>
                <th class="py-2 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-stone-800/70">
              <tr v-for="p in admin.productosEliminados" :key="p.id">
                <td class="py-2.5 pr-2">
                  <p class="font-semibold text-stone-200">{{ p.nombre }}</p>
                  <p v-if="p.eliminado_en" class="text-[11px] text-stone-500">
                    Eliminado: {{ new Date(p.eliminado_en).toLocaleString('es-MX') }}
                  </p>
                </td>
                <td class="py-2.5 pr-2 text-right font-bold tabular-nums text-stone-400">${{ p.precio_base_mxn }}</td>
                <td class="py-2.5">
                  <div class="flex flex-wrap justify-end gap-2">
                    <button
                      type="button"
                      :disabled="admin.loading"
                      class="min-h-9 rounded-lg border border-emerald-500/50 bg-emerald-950/40 px-3 py-1.5 text-xs font-semibold text-emerald-200 hover:bg-emerald-900/50 disabled:opacity-50 cursor-pointer"
                      @click="onRestaurarProducto(p)"
                    >
                      Restaurar
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <ReglasUpsellPanel v-if="auth.hasPermission('catalogo.gestionar')" class="lg:col-span-3" />
    </div>

    <!-- Sub-vista Usuarios y PIN -->
    <div v-else-if="subTab === 'usuarios'" class="grid gap-4 lg:grid-cols-3">
      <form class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3" @submit.prevent="submitUsuario">
        <h3 class="text-sm font-bold text-birria-dorado">{{ usrId ? 'Editar Usuario' : 'Nuevo Usuario' }}</h3>
        <input v-model="usrNombre" name="usr_nombre" required placeholder="Nombre completo" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <input v-model="usrEmail" name="usr_email" required type="email" placeholder="Correo electrónico" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <input v-model="usrPassword" name="usr_password" :required="!usrId" type="password" placeholder="Contraseña (mín. 8)" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <input v-model="usrPin" name="usr_pin" type="password" inputmode="numeric" placeholder="PIN supervisor (4-16 dígitos)" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <fieldset class="space-y-1.5 rounded-xl border border-stone-800 bg-stone-950/70 p-3">
          <legend class="px-1 text-[11px] font-semibold text-stone-400">Roles (mínimo 1)</legend>
          <div class="grid grid-cols-2 gap-2">
            <label
              v-for="r in ROLES_DISPONIBLES"
              :key="r.value"
              class="flex min-h-10 items-center gap-2 rounded-lg border px-2.5 text-xs cursor-pointer"
              :class="usrRoles.includes(r.value) ? 'border-birria-ambar/60 bg-birria-guinda/30 text-amber-100' : 'border-stone-800 bg-stone-900 text-stone-300'"
            >
              <input
                type="checkbox"
                :value="r.value"
                :checked="usrRoles.includes(r.value)"
                class="h-4 w-4 accent-amber-500"
                @change="toggleUsrRol(r.value)"
              />
              <span>{{ r.label }}</span>
            </label>
          </div>
        </fieldset>
        <div class="flex gap-2">
          <button type="submit" :disabled="admin.loading" class="min-h-11 flex-1 rounded-xl bg-birria-guinda text-xs font-bold text-amber-100 cursor-pointer">
            {{ usrId ? 'Guardar Cambios' : 'Crear Usuario' }}
          </button>
          <button v-if="usrId" type="button" class="min-h-11 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer" @click="limpiarUsuario">
            Cancelar
          </button>
        </div>
      </form>

      <div class="lg:col-span-2 rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3 overflow-x-auto">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h3 class="text-sm font-bold text-stone-100">Usuarios Registrados</h3>
        </div>
        <table class="w-full text-left text-xs">
          <thead class="border-b border-stone-800 text-stone-400">
            <tr>
              <th class="py-2">Usuario</th>
              <th class="py-2">Rol</th>
              <th class="py-2">PIN</th>
              <th class="py-2 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-800/70">
            <tr v-for="u in admin.usuarios" :key="u.id">
              <td class="py-2.5 pr-2">
                <p class="font-semibold text-stone-100">{{ u.nombre }}</p>
                <p class="text-[11px] text-stone-400">{{ u.email }}</p>
              </td>
              <td class="py-2.5 pr-2 uppercase text-stone-300">{{ u.roles.join(', ') }}</td>
              <td class="py-2.5 pr-2">
                <span :class="u.tiene_pin ? 'text-emerald-300' : 'text-stone-500'">
                  {{ u.tiene_pin ? 'Configurado' : 'Sin PIN' }}
                </span>
              </td>
              <td class="py-2.5">
                <div class="flex flex-wrap justify-end gap-2">
                  <button
                    type="button"
                    class="min-h-9 rounded-lg border border-amber-500/40 bg-amber-950/30 px-2.5 py-1.5 text-xs font-semibold text-amber-300 hover:bg-amber-900/40 cursor-pointer"
                    @click="editarUsuario(u)"
                  >
                    Editar
                  </button>
                  <button
                    v-if="u.id !== auth.usuario?.id"
                    type="button"
                    class="min-h-9 rounded-lg border border-red-500/40 bg-red-950/30 px-2.5 py-1.5 text-xs font-semibold text-red-300 hover:bg-red-900/40 cursor-pointer"
                    @click="solicitarEliminarUsuario(u)"
                  >
                    Eliminar
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Modal Galería de Imágenes -->
    <div v-if="productoGaleria" class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4">
      <div class="w-full max-w-lg rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-birria-dorado">Galería — {{ productoGaleria.nombre }}</h3>
          <button type="button" class="text-xs text-stone-400 hover:text-stone-100 cursor-pointer" @click="productoGaleria = null">Cerrar</button>
        </div>

        <label class="block rounded-xl border border-dashed border-stone-700 bg-stone-950 p-3 text-center text-xs text-stone-300 cursor-pointer hover:border-birria-ambar">
          <span>+ Subir imagen (JPG, PNG, WebP, AVIF · máx. 5 MB)</span>
          <input type="file" accept="image/jpeg,image/png,image/webp,image/avif" class="hidden" @change="onSubirArchivo" />
        </label>

        <div v-if="!productoGaleria.imagenes?.length" class="py-6 text-center text-xs text-stone-500">
          Este producto aún no tiene imágenes asignadas.
        </div>
        <div v-else class="grid grid-cols-2 gap-3 max-h-80 overflow-y-auto">
          <div v-for="img in productoGaleria.imagenes" :key="img.id" class="rounded-xl border border-stone-800 bg-stone-950 p-2 space-y-2">
            <img :src="img.url" :alt="img.texto_alternativo ?? productoGaleria.nombre" class="h-28 w-full rounded-lg object-cover" />
            <div class="flex items-center justify-between gap-1 text-[11px]">
              <button
                v-if="!img.es_principal"
                type="button"
                class="rounded bg-stone-800 px-2 py-1 text-amber-300 hover:bg-stone-700 cursor-pointer"
                @click="onMarcarPrincipal(img.id)"
              >
                Usar default
              </button>
              <span v-else class="inline-flex items-center gap-1 rounded bg-birria-guinda px-2 py-1 font-bold text-amber-100">
                <Star class="h-3 w-3 shrink-0 fill-amber-300 text-amber-300" />
                <span>Default</span>
              </span>
              <button type="button" class="text-red-400 hover:underline cursor-pointer" @click="onEliminarImagen(img.id)">Quitar</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <PublicarFacebookModal
      :abierto="facebookModalAbierto"
      :productos="admin.productos"
      :producto-inicial="productoParaFacebook"
      @cerrar="facebookModalAbierto = false"
      @publicado="onPublicadoFacebook"
    />

    <!-- Modal Confirmación de Eliminación con PIN -->
    <div
      v-if="confirmacionEliminar"
      data-testid="modal-confirmar-eliminacion"
      role="dialog"
      aria-modal="true"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
    >
      <form
        class="w-full max-w-sm max-h-[90dvh] overflow-y-auto rounded-2xl border border-red-800/70 bg-stone-900 p-5 space-y-4"
        @submit.prevent="confirmarEliminacion"
      >
        <div class="space-y-1">
          <h3 class="text-base font-bold text-red-300">
            Confirmar eliminación de {{ confirmacionEliminar.tipo === 'producto' ? 'producto' : 'usuario' }}
          </h3>
          <p class="text-xs text-stone-300">
            ¿Seguro que deseas eliminar
            <strong class="text-stone-100">{{ confirmacionEliminar.nombre }}</strong>?
            Ingresa un PIN de supervisor (administrador o gerente) para confirmar.
          </p>
        </div>

        <div class="space-y-1.5">
          <label for="pin-eliminacion" class="block text-xs font-semibold text-stone-300">
            PIN de autorización
          </label>
          <input
            id="pin-eliminacion"
            v-model="pinEliminar"
            data-testid="input-pin-eliminacion"
            type="password"
            inputmode="numeric"
            autocomplete="one-time-code"
            placeholder="4-16 dígitos"
            class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
          />
        </div>

        <p
          v-if="errorEliminarPin"
          role="alert"
          class="rounded-xl border border-red-700/60 bg-red-950/60 px-3 py-2 text-xs text-red-200"
        >
          {{ errorEliminarPin }}
        </p>

        <div class="flex justify-end gap-2">
          <button
            type="button"
            :disabled="eliminando"
            class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs text-stone-300 cursor-pointer disabled:opacity-50"
            @click="cerrarModalEliminar"
          >
            Cancelar
          </button>
          <button
            type="submit"
            data-testid="btn-confirmar-eliminacion"
            :disabled="eliminando"
            class="min-h-11 rounded-xl bg-red-700 px-4 text-xs font-bold text-white hover:bg-red-600 cursor-pointer disabled:opacity-50"
          >
            {{ eliminando ? 'Eliminando...' : 'Confirmar eliminación' }}
          </button>
        </div>
      </form>
    </div>
  </section>
</template>
