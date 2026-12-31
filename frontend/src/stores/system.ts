import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

export interface HealthResponse {
  status: 'ok' | 'degraded'
  app: string
  timestamp: string
  checks: {
    database: boolean
    redis: boolean
  }
}

export const useSystemStore = defineStore('system', () => {
  const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true)
  const loading = ref(false)
  const health = ref<HealthResponse | null>(null)
  const errorMessage = ref<string | null>(null)

  const apiBaseUrl = import.meta.env.VITE_API_BASE_URL ?? 'http://api.pos-birria.localhost/api/v1'

  /** Modales de cobro abiertos: mientras haya uno, la app no se recarga sola. */
  const cobros = ref(new Set<string>())
  const cobroAbierto = computed(() => cobros.value.size > 0)
  const actualizacionPendiente = ref(false)

  function marcarCobro(origen: string, abierto: boolean) {
    if (abierto) cobros.value.add(origen)
    else cobros.value.delete(origen)
  }

  function syncOnlineState() {
    isOnline.value = navigator.onLine
  }

  async function checkHealth() {
    if (loading.value) return
    loading.value = true
    errorMessage.value = null
    try {
      const response = await fetch(`${apiBaseUrl}/health`, {
        headers: { Accept: 'application/json' },
      })
      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`)
      }
      health.value = (await response.json()) as HealthResponse
    } catch (error) {
      errorMessage.value = error instanceof Error ? error.message : 'Sin conexión con la API'
    } finally {
      loading.value = false
    }
  }

  return {
    isOnline,
    loading,
    health,
    errorMessage,
    apiBaseUrl,
    syncOnlineState,
    cobroAbierto,
    actualizacionPendiente,
    marcarCobro,
    checkHealth,
  }
})
