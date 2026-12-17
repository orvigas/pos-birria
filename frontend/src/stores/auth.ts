import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { apiFetch, ApiError } from '../services/api'

export interface UsuarioAuth {
  id: number
  nombre: string
  email: string
  activo: boolean
  roles: string[]
  permisos: string[]
}

export interface TerminalAuth {
  id: number
  codigo: string
  nombre: string
  activa: boolean
}

const STORAGE_KEY = 'pos_birria_auth_v1'

interface StoredSession {
  token: string
  usuario: UsuarioAuth
  terminal: TerminalAuth
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref<string | null>(null)
  const usuario = ref<UsuarioAuth | null>(null)
  const terminal = ref<TerminalAuth | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)

  const isAuthenticated = computed(() => Boolean(token.value && usuario.value && terminal.value))

  function hasPermission(permiso: string): boolean {
    return Array.isArray(usuario.value?.permisos) && usuario.value.permisos.includes(permiso)
  }

  function hydrateFromStorage(): void {
    try {
      const raw = localStorage.getItem(STORAGE_KEY)
      if (!raw) return
      const parsed = JSON.parse(raw) as StoredSession
      token.value = parsed.token
      usuario.value = parsed.usuario
      terminal.value = parsed.terminal
    } catch {
      localStorage.removeItem(STORAGE_KEY)
    }
  }

  function persistToStorage(): void {
    if (token.value && usuario.value && terminal.value) {
      const payload: StoredSession = {
        token: token.value,
        usuario: usuario.value,
        terminal: terminal.value,
      }
      localStorage.setItem(STORAGE_KEY, JSON.stringify(payload))
    } else {
      localStorage.removeItem(STORAGE_KEY)
    }
  }

  async function login(email: string, password: string, terminalCodigo: string): Promise<boolean> {
    if (loading.value) return false
    loading.value = true
    error.value = null
    try {
      const response = await apiFetch<{
        data: { token: string; usuario: UsuarioAuth; terminal: TerminalAuth }
      }>('/auth/login', {
        method: 'POST',
        body: { email, password, terminal_codigo: terminalCodigo },
      })

      token.value = response.data.token
      usuario.value = response.data.usuario
      terminal.value = response.data.terminal
      persistToStorage()
      return true
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'No fue posible iniciar sesión.'
      return false
    } finally {
      loading.value = false
    }
  }

  async function logout(): Promise<void> {
    if (loading.value) return
    loading.value = true
    try {
      if (token.value) {
        await apiFetch('/auth/logout', {
          method: 'POST',
          token: token.value,
          terminalId: terminal.value?.id,
        }).catch(() => undefined)
      }
    } finally {
      token.value = null
      usuario.value = null
      terminal.value = null
      persistToStorage()
      loading.value = false
    }
  }

  return {
    token,
    usuario,
    terminal,
    loading,
    error,
    isAuthenticated,
    hasPermission,
    hydrateFromStorage,
    login,
    logout,
  }
})
