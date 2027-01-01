import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiFetch } from '../services/api'
import { useAuthStore } from './auth'
import { useCatalogoStore } from './catalogo'

export interface AdminProductoImagen {
  id: number
  url: string
  texto_alternativo: string | null
  es_principal: boolean
  orden_display: number
}

export interface AdminProducto {
  id: number
  sku: string | null
  nombre: string
  descripcion: string | null
  tipo: 'simple' | 'combo' | 'especial'
  precio_base_mxn: string
  activo: boolean
  eliminado_en?: string | null
  categorias: Array<{ id: number; nombre: string }>
  menu_ids?: number[]
  combo_grupo_ids?: number[]
  imagen_principal?: { id: number; url: string; texto_alternativo: string | null } | null
  imagenes?: AdminProductoImagen[]
}

export interface AdminComboGrupo {
  id: number
  nombre: string
  cantidad_requerida: number
  precio_incluido_mxn: string | null
  producto_ids: number[]
}

export interface AdminCombo {
  id: number
  nombre: string
  precio_base_mxn: string
  grupos: AdminComboGrupo[]
}

export interface AdminUsuario {
  id: number
  nombre: string
  email: string
  activo: boolean
  tiene_pin: boolean
  roles: string[]
}

export interface ReglaUpsell {
  id: number
  producto_origen: { id: number; nombre: string } | null
  categoria_origen: { id: number; nombre: string } | null
  producto_sugerido: { id: number; nombre: string } | null
  mensaje_corto: string
  prioridad: number
  activo: boolean
  exclusion_ids: number[]
}

export interface ReglaUpsellPayload {
  id?: number
  producto_origen_id?: number | null
  categoria_origen_id?: number | null
  producto_sugerido_id?: number
  mensaje_corto?: string
  prioridad?: number
  activo?: boolean
  exclusion_ids?: number[]
}

export interface ConversionUpsell {
  ofrecidas: number
  aceptadas: number
  en_orden: number
  tasa_pct: number
}

export interface AdminHorario {
  id: number
  nombre: string
  hora_inicio: string
  hora_fin: string
  activo: boolean
  dias: number[]
  menu_ids?: number[]
  es_vigente_ahora?: boolean
}

export interface MenuOverrideEstado {
  modo: 'auto' | 'manual'
  menu_vigente_ids: number[]
  horario_vigente_id: number | null
  override: {
    modo: 'manual'
    menu_id: number
    expira_en: string | null
    usuario_id: number | null
    actualizado_en: string
  } | null
  catalogo_version: number
}

export interface AdminHorarioExcepcion {
  id: number
  fecha: string
  tipo: 'cerrado' | 'horario_especial'
  hora_inicio: string | null
  hora_fin: string | null
  motivo_interno: string | null
  mensaje_publico: string | null
  activo: boolean
}

export interface HorarioExcepcionPayload {
  id?: number
  fecha: string
  tipo: 'cerrado' | 'horario_especial'
  hora_inicio?: string | null
  hora_fin?: string | null
  motivo_interno?: string | null
  mensaje_publico?: string | null
  activo?: boolean
}

export interface HorarioPayload {
  id?: number
  nombre: string
  hora_inicio: string
  hora_fin: string
  activo?: boolean
  dias: number[]
  menu_ids?: number[]
}

export const useAdminStore = defineStore('admin', () => {
  const auth = useAuthStore()
  const catalogo = useCatalogoStore()

  const productos = ref<AdminProducto[]>([])
  const productosEliminados = ref<AdminProducto[]>([])
  const combos = ref<AdminCombo[]>([])
  const usuarios = ref<AdminUsuario[]>([])
  const horarios = ref<AdminHorario[]>([])
  const horarioExcepciones = ref<AdminHorarioExcepcion[]>([])
  const menuOverride = ref<MenuOverrideEstado | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function cargarProductos(): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: AdminProducto[] }>('/catalogo/productos?per_page=100', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      productos.value = res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error cargando productos.'
    } finally {
      loading.value = false
    }
  }

  async function guardarProducto(payload: {
    id?: number
    sku?: string | null
    nombre: string
    descripcion?: string | null
    precio_base_mxn: string
    categoria_ids?: number[]
    menu_ids?: number[]
    combo_grupo_ids?: number[]
  }): Promise<AdminProducto | null> {
    if (!auth.token) return null
    loading.value = true
    error.value = null
    try {
      const url = payload.id ? `/catalogo/productos/${payload.id}` : '/catalogo/productos'
      const method = payload.id ? 'PUT' : 'POST'
      const res = await apiFetch<{ data?: AdminProducto }>(url, {
        method,
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: payload,
      })
      await Promise.all([cargarProductos(), catalogo.sincronizarCatalogo()])
      const savedId = res?.data?.id ?? payload.id
      if (savedId) {
        return productos.value.find((p) => p.id === savedId) ?? res?.data ?? null
      }
      return res?.data ?? null
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error guardando producto.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function cargarCombos(): Promise<void> {
    if (!auth.token) return
    try {
      const res = await apiFetch<{ data: AdminCombo[] }>('/catalogo/combos', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      combos.value = res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error cargando combos.'
    }
  }

  async function guardarPrecioIncluido(grupoId: number, precio: string | null): Promise<boolean> {
    if (!auth.token) return false
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/catalogo/combo-grupos/${grupoId}`, {
        method: 'PATCH',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: { precio_incluido_mxn: precio },
      })
      await Promise.all([cargarCombos(), catalogo.sincronizarCatalogo()])
      return true
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error guardando el precio incluido.'
      return false
    } finally {
      loading.value = false
    }
  }

  async function cargarProductosEliminados(): Promise<void> {
    if (!auth.token) return
    error.value = null
    try {
      const res = await apiFetch<{ data: AdminProducto[] }>('/catalogo/productos?eliminados=1&per_page=100', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      productosEliminados.value = res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error cargando productos eliminados.'
    }
  }

  async function eliminarProducto(id: number, pinAutorizacion: string): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/catalogo/productos/${id}`, {
        method: 'DELETE',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: { pin_autorizacion: pinAutorizacion },
      })
      await Promise.all([cargarProductos(), cargarProductosEliminados(), catalogo.sincronizarCatalogo()])
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo eliminar el producto.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function restaurarProducto(id: number): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/catalogo/productos/${id}/restaurar`, {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      await Promise.all([cargarProductos(), cargarProductosEliminados(), catalogo.sincronizarCatalogo()])
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo restaurar el producto.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function cargarUsuarios(): Promise<void> {
    if (!auth.token || !auth.hasPermission('seguridad.usuarios.gestionar')) return
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: AdminUsuario[] }>('/seguridad/usuarios?per_page=100', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      usuarios.value = res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error cargando usuarios.'
    } finally {
      loading.value = false
    }
  }

  async function guardarUsuario(payload: {
    id?: number
    nombre: string
    email: string
    password?: string
    pin?: string
    roles?: string[]
    rol?: 'administrador' | 'gerente' | 'cajero' | 'repartidor'
  }): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const url = payload.id ? `/seguridad/usuarios/${payload.id}` : '/seguridad/usuarios'
      const method = payload.id ? 'PUT' : 'POST'
      const roles = payload.roles?.length
        ? payload.roles
        : payload.rol
          ? [payload.rol]
          : ['cajero']
      await apiFetch(url, {
        method,
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: { ...payload, roles },
      })
      await cargarUsuarios()
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error guardando usuario.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function eliminarUsuario(id: number, pinAutorizacion: string): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/seguridad/usuarios/${id}`, {
        method: 'DELETE',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: { pin_autorizacion: pinAutorizacion },
      })
      await cargarUsuarios()
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo eliminar el usuario.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function subirImagenProducto(productoId: number, archivo: File, esPrincipal = false): Promise<AdminProductoImagen[]> {
    if (!auth.token) return []
    loading.value = true
    error.value = null
    try {
      const form = new FormData()
      form.append('archivo', archivo)
      if (esPrincipal) form.append('es_principal', '1')
      const res = await apiFetch<{ data: AdminProductoImagen[] }>(`/catalogo/productos/${productoId}/imagenes`, {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: form,
      })
      await cargarProductos()
      return res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error subiendo imagen.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function marcarImagenPrincipal(productoId: number, imagenId: number): Promise<AdminProductoImagen[]> {
    if (!auth.token) return []
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: AdminProductoImagen[] }>(`/catalogo/productos/${productoId}/imagenes/${imagenId}`, {
        method: 'PATCH',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: { es_principal: true },
      })
      await cargarProductos()
      return res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error cambiando imagen principal.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function eliminarImagenProducto(productoId: number, imagenId: number): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/catalogo/productos/${productoId}/imagenes/${imagenId}`, {
        method: 'DELETE',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      await cargarProductos()
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error eliminando imagen.'
      throw err
    } finally {
      loading.value = false
    }
  }

  const reglasUpsell = ref<ReglaUpsell[]>([])
  const conversionUpsell = ref<ConversionUpsell | null>(null)

  async function cargarReglasUpsell(): Promise<void> {
    if (!auth.token) return
    error.value = null
    try {
      const res = await apiFetch<{ data: ReglaUpsell[]; meta: { conversion_30d: ConversionUpsell } }>('/catalogo/reglas-upsell', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      reglasUpsell.value = res.data
      conversionUpsell.value = res.meta.conversion_30d
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error cargando las sugerencias.'
    }
  }

  async function mutarReglaUpsell(url: string, method: 'POST' | 'PUT' | 'DELETE', body?: ReglaUpsellPayload): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(url, { method, token: auth.token, terminalId: auth.terminal?.id ?? null, body })
      await cargarReglasUpsell()
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo guardar la sugerencia.'
      throw err
    } finally {
      loading.value = false
    }
  }

  function guardarReglaUpsell({ id, ...body }: ReglaUpsellPayload): Promise<void> {
    return id
      ? mutarReglaUpsell(`/catalogo/reglas-upsell/${id}`, 'PUT', body)
      : mutarReglaUpsell('/catalogo/reglas-upsell', 'POST', body)
  }

  function eliminarReglaUpsell(id: number): Promise<void> {
    return mutarReglaUpsell(`/catalogo/reglas-upsell/${id}`, 'DELETE')
  }

  async function cargarHorariosAdmin(): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: AdminHorario[] }>('/catalogo/horarios?incluir_inactivos=1', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      horarios.value = res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error cargando horarios.'
    } finally {
      loading.value = false
    }
  }

  async function guardarHorario({ id, ...body }: HorarioPayload): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(id ? `/catalogo/horarios/${id}` : '/catalogo/horarios', {
        method: id ? 'PUT' : 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body,
      })
      await cargarHorariosAdmin()
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo guardar el horario.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function cargarHorarioExcepciones(): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: AdminHorarioExcepcion[] }>('/catalogo/horarios/excepciones', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      horarioExcepciones.value = res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error cargando excepciones de horario.'
    } finally {
      loading.value = false
    }
  }

  async function guardarHorarioExcepcion({ id, ...body }: HorarioExcepcionPayload): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(id ? `/catalogo/horarios/excepciones/${id}` : '/catalogo/horarios/excepciones', {
        method: id ? 'PATCH' : 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body,
      })
      await cargarHorarioExcepciones()
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo guardar la excepción.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function eliminarHorarioExcepcion(id: number): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/catalogo/horarios/excepciones/${id}`, {
        method: 'DELETE',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      await cargarHorarioExcepciones()
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo eliminar la excepción.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function cargarMenuOverride(): Promise<void> {
    if (!auth.token) return
    error.value = null
    try {
      const res = await apiFetch<{ data: MenuOverrideEstado }>('/admin/catalogo/menu-override', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      menuOverride.value = res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error consultando el menú vigente.'
    }
  }

  async function guardarMenuOverride(payload: {
    modo: 'auto' | 'manual'
    menu_id?: number | null
    expira_en?: string | null
  }): Promise<MenuOverrideEstado | null> {
    if (!auth.token) return null
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: MenuOverrideEstado }>('/admin/catalogo/menu-override', {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: payload,
      })
      menuOverride.value = res.data
      await catalogo.sincronizarCatalogo()
      return res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo actualizar el override de menú.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function invalidarCacheCatalogo(): Promise<{
    catalogo_version: number
    menu_vigente_ids: number[]
    override: MenuOverrideEstado['override']
  } | null> {
    if (!auth.token) return null
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{
        data: {
          catalogo_version: number
          menu_vigente_ids: number[]
          override: MenuOverrideEstado['override']
        }
      }>('/admin/catalogo/cache/invalidar', {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      await Promise.all([cargarMenuOverride(), catalogo.sincronizarCatalogo()])
      return res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo invalidar la caché.'
      throw err
    } finally {
      loading.value = false
    }
  }

  return {
    combos,
    cargarCombos,
    guardarPrecioIncluido,
    reglasUpsell,
    conversionUpsell,
    cargarReglasUpsell,
    guardarReglaUpsell,
    eliminarReglaUpsell,
    productos,
    productosEliminados,
    usuarios,
    horarios,
    horarioExcepciones,
    menuOverride,
    loading,
    error,
    cargarProductos,
    cargarProductosEliminados,
    guardarProducto,
    eliminarProducto,
    restaurarProducto,
    subirImagenProducto,
    marcarImagenPrincipal,
    eliminarImagenProducto,
    cargarUsuarios,
    guardarUsuario,
    eliminarUsuario,
    cargarHorariosAdmin,
    guardarHorario,
    cargarHorarioExcepciones,
    guardarHorarioExcepcion,
    eliminarHorarioExcepcion,
    cargarMenuOverride,
    guardarMenuOverride,
    invalidarCacheCatalogo,
  }
})
