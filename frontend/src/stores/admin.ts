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
  categorias: Array<{ id: number; nombre: string }>
  menu_ids?: number[]
  imagen_principal?: { id: number; url: string; texto_alternativo: string | null } | null
  imagenes?: AdminProductoImagen[]
}

export interface AdminUsuario {
  id: number
  nombre: string
  email: string
  activo: boolean
  tiene_pin: boolean
  roles: string[]
}

export const useAdminStore = defineStore('admin', () => {
  const auth = useAuthStore()
  const catalogo = useCatalogoStore()

  const productos = ref<AdminProducto[]>([])
  const usuarios = ref<AdminUsuario[]>([])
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
  }): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const url = payload.id ? `/catalogo/productos/${payload.id}` : '/catalogo/productos'
      const method = payload.id ? 'PUT' : 'POST'
      await apiFetch(url, {
        method,
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: payload,
      })
      await Promise.all([cargarProductos(), catalogo.sincronizarCatalogo()])
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error guardando producto.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function eliminarProducto(id: number): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/catalogo/productos/${id}`, {
        method: 'DELETE',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      await Promise.all([cargarProductos(), catalogo.sincronizarCatalogo()])
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo eliminar el producto.'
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
    rol: 'administrador' | 'gerente' | 'cajero'
  }): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const url = payload.id ? `/seguridad/usuarios/${payload.id}` : '/seguridad/usuarios'
      const method = payload.id ? 'PUT' : 'POST'
      await apiFetch(url, {
        method,
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: payload,
      })
      await cargarUsuarios()
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error guardando usuario.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function eliminarUsuario(id: number): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/seguridad/usuarios/${id}`, {
        method: 'DELETE',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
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

  return {
    productos,
    usuarios,
    loading,
    error,
    cargarProductos,
    guardarProducto,
    eliminarProducto,
    subirImagenProducto,
    marcarImagenPrincipal,
    eliminarImagenProducto,
    cargarUsuarios,
    guardarUsuario,
    eliminarUsuario,
  }
})
