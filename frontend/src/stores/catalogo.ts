import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { posDb } from '../db/dexie'
import { apiFetchConditional, ApiError } from '../services/api'
import { useAuthStore } from './auth'

export interface SyncHorario {
  id: number
  nombre: string
  hora_inicio: string
  hora_fin: string
  dias: number[]
  menu_ids: number[]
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
  categoria_ids: number[]
  modificador_ids: number[]
  combo_items: SyncComboItem[]
  combo_grupos: SyncComboGrupo[]
}

export interface CatalogoSnapshot {
  mode: 'full' | 'delta'
  sync_version: number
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

const CACHE_KEY = 'catalogo_snapshot_v1'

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
      // SYS-CUSTOM (especial) siempre disponible; los demás si están en el menú activo (o todos si no hay menú asignado)
      const enMenu =
        p.tipo === 'especial' ||
        precioPorProducto.size === 0 ||
        precioPorProducto.has(p.id)
      if (!enMenu) return false

      if (categoriaId !== null && !p.categoria_ids.includes(categoriaId)) {
        return false
      }

      if (term !== '' && !p.nombre.toLowerCase().includes(term)) {
        return false
      }

      return true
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
  const categoriaSeleccionadaId = ref<number | null>(null)
  const busqueda = ref('')
  const loading = ref(false)
  const error = ref<string | null>(null)

  const categorias = computed(() => snapshot.value?.categorias ?? [])

  const menuIdsVigentes = computed(() =>
    snapshot.value ? resolverMenuVigente(snapshot.value, new Date()) : [],
  )

  const productosVisibles = computed(() => {
    if (!snapshot.value) return []
    return filtrarProductosCatalogo(
      snapshot.value,
      menuIdsVigentes.value,
      categoriaSeleccionadaId.value,
      busqueda.value,
    )
  })

  async function hidratarDesdeDexie(): Promise<void> {
    try {
      const cached = await posDb.catalog.get(CACHE_KEY)
      if (cached) {
        snapshot.value = cached.payload as CatalogoSnapshot
        etag.value = cached.etag ?? null
        lastSyncedAt.value = cached.updatedAt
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
        snapshot.value = res.data.data
        etag.value = res.etag
        lastSyncedAt.value = res.data.data.synced_at

        try {
          await posDb.catalog.put({
            key: CACHE_KEY,
            payload: res.data.data,
            etag: res.etag ?? undefined,
            updatedAt: res.data.data.synced_at,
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

  return {
    snapshot,
    etag,
    lastSyncedAt,
    categoriaSeleccionadaId,
    busqueda,
    loading,
    error,
    categorias,
    menuIdsVigentes,
    productosVisibles,
    hidratarDesdeDexie,
    sincronizarCatalogo,
  }
})
