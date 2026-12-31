import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { aDatosPlanos, posDb } from '../db/dexie'
import { apiFetch, apiFetchConditional, ApiError } from '../services/api'
import { useAuthStore } from './auth'
import { useCajaStore } from './caja'

export interface SyncHorario {
  id: number
  nombre: string
  hora_inicio: string
  hora_fin: string
  dias: number[]
  menu_ids: number[]
  es_vigente_ahora?: boolean
}

export interface SyncMenuProducto {
  producto_id: number
  precio_menu_mxn: string | null
  orden_display: number
  activo: boolean
}

export interface SyncMenu {
  id: number
  nombre: string
  descripcion: string | null
  orden_display?: number
  productos: SyncMenuProducto[]
}

export interface SyncCategoria {
  id: number
  nombre: string
  orden_display: number
}

export interface SyncModificador {
  id: number
  nombre: string
  precio_extra_mxn: string
}

export interface SyncComboItem {
  componente_producto_id: number
  nombre: string
  cantidad: number
}

export interface SyncComboGrupoOpcion {
  producto_id: number
  nombre: string
  precio_extra_mxn: string
  activo: boolean
  agotado_hoy?: boolean
}

export interface SyncComboGrupo {
  id: number
  nombre: string
  cantidad_requerida: number
  orden_display: number
  opciones: SyncComboGrupoOpcion[]
}

export interface SyncProducto {
  id: number
  sku: string | null
  nombre: string
  descripcion: string | null
  tipo: 'simple' | 'combo' | 'especial'
  precio_base_mxn: string
  tasa_iva: string
  agotado_hoy: boolean
  categoria_ids: number[]
  modificador_ids: number[]
  combo_items: SyncComboItem[]
  combo_grupos: SyncComboGrupo[]
}

export interface CatalogoSnapshot {
  mode: 'full' | 'delta'
  sync_version: number
  catalogo_version?: number
  menu_vigente_ids?: number[]
  horario_vigente_id?: number | null
  override_activo?: boolean
  synced_at: string
  horarios: SyncHorario[]
  menus: SyncMenu[]
  categorias: SyncCategoria[]
  productos: SyncProducto[]
  modificadores: SyncModificador[]
}

export interface ProductoConPrecio extends SyncProducto {
  precio_efectivo_mxn: string
  orden_display: number
}

export interface ProductoEnMenu extends ProductoConPrecio {
  menu_id: number | null
  menu_nombre: string | null
}

export interface GrupoMenuCatalogo {
  key: string
  menu_id: number | null
  nombre: string
  descripcion: string | null
  es_vigente: boolean
  es_especial: boolean
  productos: ProductoEnMenu[]
}

export interface MenuChipResumen {
  id: number
  nombre: string
  es_vigente: boolean
  total_productos: number
}

const CACHE_KEY = 'catalogo_snapshot_v1'

/**
 * Resuelve los IDs de menús asociados a un horario específico (p. ej. turno abierto en caja).
 */
export function resolverMenusPorHorario(
  snapshot: CatalogoSnapshot,
  horarioId: number | null | undefined,
): number[] {
  if (!horarioId) return []
  const horario = snapshot.horarios.find((h) => h.id === horarioId)
  return horario ? [...horario.menu_ids] : []
}

/**
 * Resuelve los IDs de menús vigentes localmente según día ISO (1=Lun..7=Dom) y hora HH:MM:SS.
 * Funciona 100% Offline sin consultar el servidor.
 */
export function resolverMenuVigente(snapshot: CatalogoSnapshot, fecha: Date): number[] {
  const jsDay = fecha.getDay() // 0=Dom..6=Sab
  const diaIso = jsDay === 0 ? 7 : jsDay
  const hh = String(fecha.getHours()).padStart(2, '0')
  const mm = String(fecha.getMinutes()).padStart(2, '0')
  const ss = String(fecha.getSeconds()).padStart(2, '0')
  const hora = `${hh}:${mm}:${ss}`

  const menuIds = new Set<number>()
  for (const horario of snapshot.horarios) {
    if (
      horario.dias.includes(diaIso) &&
      horario.hora_inicio <= hora &&
      horario.hora_fin >= hora
    ) {
      for (const menuId of horario.menu_ids) {
        menuIds.add(menuId)
      }
    }
  }

  return Array.from(menuIds)
}

function coincideCategoriaYBusqueda(
  p: SyncProducto,
  categoriaId: number | null,
  term: string,
): boolean {
  if (categoriaId !== null && !p.categoria_ids.includes(categoriaId)) {
    return false
  }
  if (term !== '' && !p.nombre.toLowerCase().includes(term)) {
    return false
  }
  return true
}

function ordenarMenus(menus: SyncMenu[], vigentesSet: Set<number>): SyncMenu[] {
  return [...menus].sort((a, b) => {
    const aVig = vigentesSet.has(a.id) ? 0 : 1
    const bVig = vigentesSet.has(b.id) ? 0 : 1
    if (aVig !== bVig) return aVig - bVig
    const aOrd = a.orden_display ?? 100
    const bOrd = b.orden_display ?? 100
    if (aOrd !== bOrd) return aOrd - bOrd
    return a.nombre.localeCompare(b.nombre)
  })
}

/**
 * Agrupa productos por menú respetando pertenencia M:N (productos compartidos como agua/refresco
 * aparecen dentro de cada menú al que pertenecen con su precio_menu_mxn y menu_id propios).
 */
export function agruparProductosPorMenu(
  snapshot: CatalogoSnapshot,
  menuIdsVigentes: number[],
  menuSeleccionadoId: number | null,
  categoriaId: number | null,
  busqueda: string,
): GrupoMenuCatalogo[] {
  const term = busqueda.trim().toLowerCase()
  const vigentesSet = new Set<number>(menuIdsVigentes)
  const productoPorId = new Map<number, SyncProducto>(snapshot.productos.map((p) => [p.id, p]))
  const productosAsignadosAlgunMenu = new Set<number>()

  for (const menu of snapshot.menus) {
    for (const mp of menu.productos) {
      if (mp.activo) {
        productosAsignadosAlgunMenu.add(mp.producto_id)
      }
    }
  }

  const menusFiltrados =
    menuSeleccionadoId !== null
      ? snapshot.menus.filter((m) => m.id === menuSeleccionadoId)
      : ordenarMenus(snapshot.menus, vigentesSet)

  const grupos: GrupoMenuCatalogo[] = []

  for (const menu of menusFiltrados) {
    const productosDelMenu: ProductoEnMenu[] = []

    for (const mp of menu.productos) {
      if (!mp.activo) continue
      const prod = productoPorId.get(mp.producto_id)
      if (!prod || prod.tipo === 'especial') continue
      if (!coincideCategoriaYBusqueda(prod, categoriaId, term)) continue

      productosDelMenu.push({
        ...prod,
        precio_efectivo_mxn: mp.precio_menu_mxn ?? prod.precio_base_mxn,
        orden_display: mp.orden_display,
        menu_id: menu.id,
        menu_nombre: menu.nombre,
      })
    }

    productosDelMenu.sort(
      (a, b) => a.orden_display - b.orden_display || a.nombre.localeCompare(b.nombre),
    )

    if (productosDelMenu.length > 0) {
      grupos.push({
        key: `menu-${menu.id}`,
        menu_id: menu.id,
        nombre: menu.nombre,
        descripcion: menu.descripcion,
        es_vigente: vigentesSet.has(menu.id),
        es_especial: false,
        productos: productosDelMenu,
      })
    }
  }

  // Productos simple/combo sin menú asignado: visibles bajo "Todos los menús" para evitar que queden ocultos
  if (menuSeleccionadoId === null) {
    const sinMenu: ProductoEnMenu[] = snapshot.productos
      .filter(
        (p) =>
          p.tipo !== 'especial' &&
          !productosAsignadosAlgunMenu.has(p.id) &&
          coincideCategoriaYBusqueda(p, categoriaId, term),
      )
      .map((p) => ({
        ...p,
        precio_efectivo_mxn: p.precio_base_mxn,
        orden_display: 999,
        menu_id: null,
        menu_nombre: null,
      }))
      .sort((a, b) => a.nombre.localeCompare(b.nombre))

    if (sinMenu.length > 0) {
      grupos.push({
        key: 'sin-menu',
        menu_id: null,
        nombre: 'Sin menú asignado',
        descripcion: null,
        es_vigente: false,
        es_especial: false,
        productos: sinMenu,
      })
    }
  }

  // Productos especiales del sistema (SYS-CUSTOM, SYS-DELIVERY) siempre accesibles
  const especiales: ProductoEnMenu[] = snapshot.productos
    .filter((p) => p.tipo === 'especial' && coincideCategoriaYBusqueda(p, categoriaId, term))
    .map((p) => ({
      ...p,
      precio_efectivo_mxn: p.precio_base_mxn,
      orden_display: 999,
      menu_id: null,
      menu_nombre: null,
    }))
    .sort((a, b) => a.nombre.localeCompare(b.nombre))

  if (especiales.length > 0) {
    grupos.push({
      key: 'especiales-sistema',
      menu_id: null,
      nombre: 'Especiales / Sistema',
      descripcion: null,
      es_vigente: false,
      es_especial: true,
      productos: especiales,
    })
  }

  return grupos
}

export function filtrarProductosCatalogo(
  snapshot: CatalogoSnapshot,
  menuIdsVigentes: number[],
  categoriaId: number | null,
  busqueda: string,
): ProductoConPrecio[] {
  const precioPorProducto = new Map<number, { precio: string | null; orden: number }>()

  const menusActivos =
    menuIdsVigentes.length > 0
      ? snapshot.menus.filter((m) => menuIdsVigentes.includes(m.id))
      : snapshot.menus

  for (const menu of menusActivos) {
    for (const mp of menu.productos) {
      if (!mp.activo) continue
      if (!precioPorProducto.has(mp.producto_id)) {
        precioPorProducto.set(mp.producto_id, {
          precio: mp.precio_menu_mxn,
          orden: mp.orden_display,
        })
      }
    }
  }

  const term = busqueda.trim().toLowerCase()

  return snapshot.productos
    .filter((p) => {
      const enMenu =
        p.tipo === 'especial' ||
        precioPorProducto.size === 0 ||
        precioPorProducto.has(p.id)
      if (!enMenu) return false

      return coincideCategoriaYBusqueda(p, categoriaId, term)
    })
    .map((p) => {
      const meta = precioPorProducto.get(p.id)
      return {
        ...p,
        precio_efectivo_mxn: meta?.precio ?? p.precio_base_mxn,
        orden_display: meta?.orden ?? 999,
      }
    })
    .sort((a, b) => a.orden_display - b.orden_display || a.nombre.localeCompare(b.nombre))
}

export const useCatalogoStore = defineStore('catalogo', () => {
  const snapshot = ref<CatalogoSnapshot | null>(null)
  const etag = ref<string | null>(null)
  const lastSyncedAt = ref<string | null>(null)
  const catalogoVersion = ref<number>(1)
  const menuVigenteIds = ref<number[]>([])
  const overrideActivo = ref(false)
  const ahoraReloj = ref<Date>(new Date())
  const menuSeleccionadoId = ref<number | null>(null)
  const menuInicializado = ref(false)
  const horarioIdOffline = ref<number | null>(null)
  const categoriaSeleccionadaId = ref<number | null>(null)
  const busqueda = ref('')
  const loading = ref(false)
  const error = ref<string | null>(null)
  let relojInterval: ReturnType<typeof setInterval> | null = null

  function iniciarReloj(): void {
    detenerReloj()
    ahoraReloj.value = new Date()
    relojInterval = setInterval(() => {
      ahoraReloj.value = new Date()
    }, 60_000)
  }

  function detenerReloj(): void {
    if (relojInterval !== null) {
      clearInterval(relojInterval)
      relojInterval = null
    }
  }

  const categorias = computed(() => snapshot.value?.categorias ?? [])

  const menuIdsVigentes = computed(() => {
    if (!snapshot.value) return []
    if (overrideActivo.value && menuVigenteIds.value.length > 0) {
      return menuVigenteIds.value
    }
    if (menuVigenteIds.value.length > 0) {
      return menuVigenteIds.value
    }
    const caja = useCajaStore()
    const horarioId = caja.turnoActivo?.horario_id ?? horarioIdOffline.value
    const porTurno = resolverMenusPorHorario(snapshot.value, horarioId)
    if (porTurno.length > 0) return porTurno
    return resolverMenuVigente(snapshot.value, ahoraReloj.value)
  })

  function aplicarVigenciaAutomatica(forzar = false): void {
    if (!snapshot.value) return
    const vigentes = menuIdsVigentes.value
    if (!forzar && menuInicializado.value) return
    if (vigentes.length > 0 && snapshot.value.menus.some((m) => m.id === vigentes[0])) {
      menuSeleccionadoId.value = vigentes[0] ?? null
    } else if (forzar) {
      menuSeleccionadoId.value = null
    } else {
      menuSeleccionadoId.value = null
    }
    menuInicializado.value = true
  }

  const menusDisponibles = computed<MenuChipResumen[]>(() => {
    if (!snapshot.value) return []
    const term = busqueda.value.trim().toLowerCase()
    const vigentesSet = new Set<number>(menuIdsVigentes.value)
    const productoPorId = new Map<number, SyncProducto>(
      snapshot.value.productos.map((p) => [p.id, p]),
    )

    return ordenarMenus(snapshot.value.menus, vigentesSet).map((menu) => {
      let count = 0
      for (const mp of menu.productos) {
        if (!mp.activo) continue
        const prod = productoPorId.get(mp.producto_id)
        if (!prod || prod.tipo === 'especial') continue
        if (coincideCategoriaYBusqueda(prod, categoriaSeleccionadaId.value, term)) {
          count++
        }
      }
      return {
        id: menu.id,
        nombre: menu.nombre,
        es_vigente: vigentesSet.has(menu.id),
        total_productos: count,
      }
    })
  })

  const gruposPorMenu = computed<GrupoMenuCatalogo[]>(() => {
    if (!snapshot.value) return []
    return agruparProductosPorMenu(
      snapshot.value,
      menuIdsVigentes.value,
      menuSeleccionadoId.value,
      categoriaSeleccionadaId.value,
      busqueda.value,
    )
  })

  const productosVisibles = computed(() => {
    if (!snapshot.value) return []
    return filtrarProductosCatalogo(
      snapshot.value,
      menuIdsVigentes.value,
      categoriaSeleccionadaId.value,
      busqueda.value,
    )
  })

  function seleccionarMenu(menuId: number | null): void {
    menuSeleccionadoId.value = menuId
    menuInicializado.value = true
  }

  async function inicializarMenuPorTurno(horarioId?: number | null, forzar = false): Promise<void> {
    const caja = useCajaStore()
    if (horarioId !== undefined) {
      horarioIdOffline.value = horarioId
    } else if (!caja.turnoActivo?.horario_id) {
      horarioIdOffline.value = await caja.obtenerHorarioIdOffline()
    }

    aplicarVigenciaAutomatica(forzar)
  }

  function aplicarMetadatosSnapshot(data: CatalogoSnapshot): { cambioVigencia: boolean } {
    const prevVersion = catalogoVersion.value
    const prevMenuKey = menuVigenteIds.value.join(',')
    const nextVersion = data.catalogo_version ?? data.sync_version
    const nextMenuIds = Array.isArray(data.menu_vigente_ids) ? [...data.menu_vigente_ids] : []
    const nextMenuKey = nextMenuIds.join(',')

    catalogoVersion.value = nextVersion
    menuVigenteIds.value = nextMenuIds
    overrideActivo.value = Boolean(data.override_activo)

    const cambioVersion = prevVersion !== nextVersion && prevVersion > 0
    const cambioMenus = prevMenuKey !== nextMenuKey && nextMenuIds.length > 0

    return { cambioVigencia: cambioVersion || cambioMenus }
  }

  async function hidratarDesdeDexie(): Promise<void> {
    try {
      const cached = await posDb.catalog.get(CACHE_KEY)
      if (cached) {
        const data = cached.payload as CatalogoSnapshot
        snapshot.value = data
        etag.value = cached.etag ?? null
        lastSyncedAt.value = cached.updatedAt
        aplicarMetadatosSnapshot(data)
      }
    } catch {
      // Ignorar si IndexedDB no está disponible
    }
  }

  async function sincronizarCatalogo(): Promise<boolean> {
    const auth = useAuthStore()
    if (!auth.token || loading.value) return false
    loading.value = true
    error.value = null

    try {
      if (!snapshot.value) {
        await hidratarDesdeDexie()
      }

      const res = await apiFetchConditional<{ data: CatalogoSnapshot }>('/catalogo/sync', {
        token: auth.token,
        terminalId: auth.terminal?.id,
        ifNoneMatch: etag.value,
      })

      if (res.notModified) {
        lastSyncedAt.value = new Date().toISOString()
        return true
      }

      if (res.data?.data) {
        const incoming = res.data.data
        const { cambioVigencia } = aplicarMetadatosSnapshot(incoming)
        snapshot.value = incoming
        etag.value = res.etag
        lastSyncedAt.value = incoming.synced_at

        // Decisión A3: si cambia catalogo_version o menu_vigente_ids, forzar cambio automático
        if (cambioVigencia) {
          aplicarVigenciaAutomatica(true)
        } else if (
          menuSeleccionadoId.value !== null &&
          !incoming.menus.some((m) => m.id === menuSeleccionadoId.value)
        ) {
          menuSeleccionadoId.value = null
        }

        try {
          await posDb.catalog.put({
            key: CACHE_KEY,
            payload: incoming,
            etag: res.etag ?? undefined,
            updatedAt: incoming.synced_at,
          })
        } catch {
          // No bloquea si falla escritura en IndexedDB
        }
      }

      return true
    } catch (err) {
      error.value =
        err instanceof ApiError
          ? err.message
          : 'Sin conexión — operando con el catálogo guardado en caché local.'
      return false
    } finally {
      loading.value = false
    }
  }

  async function toggleAgotadoHoy(productoId: number, agotadoHoy: boolean): Promise<boolean> {
    const auth = useAuthStore()
    if (!auth.token) return false
    error.value = null

    try {
      await apiFetch(`/catalogo/productos/${productoId}/agotado`, {
        method: 'PATCH',
        body: { agotado_hoy: agotadoHoy },
        token: auth.token,
        terminalId: auth.terminal?.id,
      })

      if (snapshot.value) {
        const updatedSnapshot: CatalogoSnapshot = {
          ...snapshot.value,
          productos: snapshot.value.productos.map((p) => {
            const comboGruposActualizados = p.combo_grupos.some((g) =>
              g.opciones.some((op) => op.producto_id === productoId),
            )
              ? p.combo_grupos.map((g) => ({
                  ...g,
                  opciones: g.opciones.map((op) =>
                    op.producto_id === productoId ? { ...op, agotado_hoy: agotadoHoy } : op,
                  ),
                }))
              : p.combo_grupos

            if (p.id !== productoId && comboGruposActualizados === p.combo_grupos) {
              return p
            }

            return {
              ...p,
              agotado_hoy: p.id === productoId ? agotadoHoy : p.agotado_hoy,
              combo_grupos: comboGruposActualizados,
            }
          }),
        }
        snapshot.value = updatedSnapshot
        etag.value = null

        try {
          await posDb.catalog.put({
            key: CACHE_KEY,
            payload: aDatosPlanos(updatedSnapshot),
            updatedAt: new Date().toISOString(),
          })
        } catch {
          // No bloquea si falla escritura en IndexedDB
        }
      }

      return true
    } catch (err) {
      error.value =
        err instanceof ApiError
          ? err.message
          : 'No fue posible actualizar la disponibilidad del producto.'
      return false
    }
  }

  return {
    snapshot,
    etag,
    lastSyncedAt,
    catalogoVersion,
    menuVigenteIds,
    overrideActivo,
    menuSeleccionadoId,
    categoriaSeleccionadaId,
    busqueda,
    loading,
    error,
    categorias,
    menuIdsVigentes,
    menusDisponibles,
    gruposPorMenu,
    productosVisibles,
    seleccionarMenu,
    inicializarMenuPorTurno,
    aplicarVigenciaAutomatica,
    iniciarReloj,
    detenerReloj,
    hidratarDesdeDexie,
    sincronizarCatalogo,
    toggleAgotadoHoy,
  }
})
