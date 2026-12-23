import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { ApiError, apiFetch } from '../services/api'
import { useAuthStore } from './auth'
import { useSystemStore } from './system'

export interface WhatsappAgenteResumen {
  id: number
  nombre: string
}

export interface WhatsappUltimoMensajeResumen {
  id: number
  direccion: 'entrante' | 'saliente_bot' | 'saliente_humano'
  tipo: 'text' | 'interactive' | 'location' | 'media' | 'system'
  contenido: string
  creado_en: string
}

export interface WhatsappConversacion {
  id: number
  wa_id: string
  nombre_perfil: string | null
  turno_caja_id: number | null
  orden_id: number | null
  orden_folio: string | null
  estado: 'abierta_handoff' | 'en_atencion' | 'resuelta'
  motivo_handoff:
    | 'solicitud_cliente'
    | 'queja_reclamo'
    | 'no_entendido_repetido'
    | 'pago_problema'
    | 'manual'
  prioridad: 1 | 2
  resumen_contexto: string | null
  asignado_a: WhatsappAgenteResumen | null
  ultimo_mensaje_entrante_en: string
  ventana_24h_activa: boolean
  ventana_24h_expira_en: string
  wa_me_url: string
  derivado_en: string
  atendido_en: string | null
  resuelto_en: string | null
  ultimo_mensaje: WhatsappUltimoMensajeResumen | null
}

export interface WhatsappMensaje {
  id: number
  conversacion_id: number
  direccion: 'entrante' | 'saliente_bot' | 'saliente_humano'
  tipo: 'text' | 'interactive' | 'location' | 'media' | 'system'
  wamid: string | null
  usuario: WhatsappAgenteResumen | null
  contenido: string
  creado_en: string
}

export const RESPUESTAS_RAPIDAS_HANDOFF: readonly string[] = [
  '¡Hola! Ya reviso tu consulta en este momento.',
  'Tu pedido ya está en preparación, te avisamos en cuanto quede listo.',
  'Lamentamos el inconveniente, con gusto te apoyamos a resolverlo de inmediato.',
  '¿Me podrías confirmar tu folio o los productos de tu pedido, por favor?',
]

export const useWhatsappHandoffStore = defineStore('whatsappHandoff', () => {
  const auth = useAuthStore()
  const system = useSystemStore()

  const conversaciones = ref<WhatsappConversacion[]>([])
  const filtroEstado = ref<'activas' | 'resueltas'>('activas')
  const conversacionActivaId = ref<number | null>(null)
  const mensajesPorConversacion = ref<Record<number, WhatsappMensaje[]>>({})
  const handoffsPendientes = ref(0)
  const handoffsUrgentes = ref(0)
  const cargandoLista = ref(false)
  const cargandoMensajes = ref(false)
  const enviando = ref(false)
  const error = ref<string | null>(null)
  const ventanaExpiradaUrl = ref<string | null>(null)

  const puedeAtender = computed(() => auth.hasPermission('whatsapp.handoff.atender'))

  const conversacionActiva = computed(
    () => conversaciones.value.find((c) => c.id === conversacionActivaId.value) ?? null,
  )

  const mensajesActivos = computed(() => {
    if (conversacionActivaId.value === null) return []
    return mensajesPorConversacion.value[conversacionActivaId.value] ?? []
  })

  function sincronizarResumenAlertas(pendientes: number, urgentes: number): void {
    handoffsPendientes.value = Math.max(0, pendientes)
    handoffsUrgentes.value = Math.max(0, urgentes)
  }

  function limpiarError(): void {
    error.value = null
    ventanaExpiradaUrl.value = null
  }

  function reemplazarConversacion(updated: WhatsappConversacion): void {
    const idx = conversaciones.value.findIndex((c) => c.id === updated.id)
    if (idx >= 0) {
      conversaciones.value[idx] = updated
    } else {
      conversaciones.value.unshift(updated)
    }
  }

  async function cargarConversaciones(estado?: 'activas' | 'resueltas'): Promise<void> {
    if (!auth.token) return
    if (estado) {
      filtroEstado.value = estado
    }
    if (!system.isOnline) {
      error.value = 'Sin conexión a internet. Reconecta para consultar chats de WhatsApp.'
      return
    }

    cargandoLista.value = true
    limpiarError()
    try {
      const resp = await apiFetch<{ data: WhatsappConversacion[] }>(
        `/whatsapp/conversaciones?estado=${filtroEstado.value}`,
        {
          token: auth.token,
          terminalId: auth.terminal?.id ?? null,
        },
      )
      conversaciones.value = resp.data
      if (filtroEstado.value === 'activas') {
        handoffsPendientes.value = resp.data.length
        handoffsUrgentes.value = resp.data.filter((c) => c.prioridad >= 2).length
      }
      if (
        conversacionActivaId.value !== null &&
        !resp.data.some((c) => c.id === conversacionActivaId.value)
      ) {
        conversacionActivaId.value = resp.data[0]?.id ?? null
      }
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudieron cargar las conversaciones.'
    } finally {
      cargandoLista.value = false
    }
  }

  async function seleccionarConversacion(id: number): Promise<void> {
    conversacionActivaId.value = id
    if (!auth.token || !system.isOnline) {
      return
    }

    cargandoMensajes.value = true
    limpiarError()
    try {
      const resp = await apiFetch<{
        data: { conversacion: WhatsappConversacion; mensajes: WhatsappMensaje[] }
      }>(`/whatsapp/conversaciones/${id}/mensajes`, {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      reemplazarConversacion(resp.data.conversacion)
      mensajesPorConversacion.value = {
        ...mensajesPorConversacion.value,
        [id]: resp.data.mensajes,
      }
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudieron cargar los mensajes.'
    } finally {
      cargandoMensajes.value = false
    }
  }

  async function tomarConversacion(id: number): Promise<boolean> {
    if (!auth.token || !system.isOnline) {
      error.value = 'Se requiere conexión a internet para tomar la conversación.'
      return false
    }

    enviando.value = true
    limpiarError()
    try {
      const resp = await apiFetch<{ data: WhatsappConversacion }>(
        `/whatsapp/conversaciones/${id}/tomar`,
        {
          method: 'POST',
          token: auth.token,
          terminalId: auth.terminal?.id ?? null,
        },
      )
      reemplazarConversacion(resp.data)
      await seleccionarConversacion(id)
      return true
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo tomar la conversación.'
      return false
    } finally {
      enviando.value = false
    }
  }

  async function enviarMensaje(id: number, contenido: string): Promise<boolean> {
    const texto = contenido.trim()
    if (!texto) return false
    if (!auth.token || !system.isOnline) {
      error.value = 'Se requiere conexión a internet para enviar mensajes.'
      return false
    }

    enviando.value = true
    limpiarError()
    try {
      const resp = await apiFetch<{ data: WhatsappMensaje }>(
        `/whatsapp/conversaciones/${id}/mensajes`,
        {
          method: 'POST',
          token: auth.token,
          terminalId: auth.terminal?.id ?? null,
          body: { contenido: texto },
        },
      )
      const actuales = mensajesPorConversacion.value[id] ?? []
      mensajesPorConversacion.value = {
        ...mensajesPorConversacion.value,
        [id]: [...actuales, resp.data],
      }
      const conv = conversaciones.value.find((c) => c.id === id)
      if (conv && conv.estado === 'abierta_handoff') {
        conv.estado = 'en_atencion'
      }
      return true
    } catch (err) {
      if (err instanceof ApiError && err.errorCode === 'VENTANA_24H_EXPIRADA') {
        const fallbackUrl = err.details?.wa_me_url
        ventanaExpiradaUrl.value = typeof fallbackUrl === 'string' ? fallbackUrl : null
      }
      error.value = err instanceof Error ? err.message : 'No se pudo enviar el mensaje.'
      return false
    } finally {
      enviando.value = false
    }
  }

  async function resolverConversacion(id: number, notificarCliente = true): Promise<boolean> {
    if (!auth.token || !system.isOnline) {
      error.value = 'Se requiere conexión a internet para resolver la conversación.'
      return false
    }

    enviando.value = true
    limpiarError()
    try {
      const resp = await apiFetch<{ data: WhatsappConversacion }>(
        `/whatsapp/conversaciones/${id}/resolver`,
        {
          method: 'POST',
          token: auth.token,
          terminalId: auth.terminal?.id ?? null,
          body: { notificar_cliente: notificarCliente },
        },
      )
      if (filtroEstado.value === 'activas') {
        conversaciones.value = conversaciones.value.filter((c) => c.id !== id)
        handoffsPendientes.value = conversaciones.value.length
        handoffsUrgentes.value = conversaciones.value.filter((c) => c.prioridad >= 2).length
        if (conversacionActivaId.value === id) {
          conversacionActivaId.value = conversaciones.value[0]?.id ?? null
        }
      } else {
        reemplazarConversacion(resp.data)
      }
      return true
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo resolver la conversación.'
      return false
    } finally {
      enviando.value = false
    }
  }

  return {
    conversaciones,
    filtroEstado,
    conversacionActivaId,
    mensajesPorConversacion,
    handoffsPendientes,
    handoffsUrgentes,
    cargandoLista,
    cargandoMensajes,
    enviando,
    error,
    ventanaExpiradaUrl,
    puedeAtender,
    conversacionActiva,
    mensajesActivos,
    sincronizarResumenAlertas,
    limpiarError,
    cargarConversaciones,
    seleccionarConversacion,
    tomarConversacion,
    enviarMensaje,
    resolverConversacion,
  }
})
